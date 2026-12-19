<?php
/**
 * Synthetic native-engine evidence for read-only selected YouTube plans.
 *
 * @package FreeLibraryTests
 */

/**
 * Exercise the current builder with actual WordPress authority and wpdb rows.
 *
 * @param array $users Disposable fixture principals.
 * @return array Compact measurements without catalogue content.
 */
function editorial_rehearsal_youtube_conversion_plan( array $users ): array {
	global $wpdb;
	require_once '/fixtures/free-library/includes/services/class-free-library-youtube-conversion-plan.php';
	$original     = $wpdb;
	$items        = editorial_rehearsal_table( 'items' );
	$versions     = editorial_rehearsal_table( 'item_versions' );
	$ids          = array();
	$seed_item    = static function ( ?string $value ) use ( $original, $items, $users, &$ids ): int {
		$id = editorial_rehearsal_item( 'plan-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
		editorial_rehearsal_assert( false !== $original->update( $items, array( 'youtube_id' => $value ), array( 'id' => $id ) ), 'Plan item seed failed.' );
		$ids[] = $id;
		return $id;
	};
	$seed_version = static function ( int $id, string $value, array $extra = array() ) use ( $original, $versions ): int {
		$data = array_merge(
			array(
				'item_id'             => $id,
				'author_id'           => 0,
				'file_type'           => 'video',
				'source_type'         => 'youtube',
				'source_value'        => $value,
				'language_code'       => 'en',
				'version_role'        => 'main',
				'timeline_group'      => 'original',
				'readiness_status'    => 'ready',
				'is_primary'          => 1,
				'provider_managed'    => 0,
				'playback_compatible' => 1,
				'source_version_id'   => null,
				'date_created'        => '2026-10-03 12:00:00',
			),
			$extra
		);
		editorial_rehearsal_assert( 1 === $original->insert( $versions, $data ), 'Plan version seed failed.' );
		return (int) $original->insert_id;
	};
	/** Read observer with one controlled independent metadata writer. */
	class Editorial_YouTube_Plan_WPDB extends wpdb {
		/**
		 * Recorded non-read statements.
		 *
		 * @var array
		 */
		public array $writes = array();
		/**
		 * Exact disposable versions table.
		 *
		 * @var string
		 */
		public string $version_table = '';
		/**
		 * One-shot drift target.
		 *
		 * @var int
		 */
		public int $drift_id = 0;
		/**
		 * Independent disposable writer.
		 *
		 * @var wpdb|null
		 */
		public ?wpdb $other = null;
		/**
		 * Observe statements and inject a change after a completed snapshot read.
		 *
		 * @param string $query Native SQL statement.
		 * @return int|bool Native wpdb result.
		 */
		public function query( $query ) {
			$sql = ltrim( (string) $query );
			if ( ! preg_match( '/^(SELECT|SHOW)\b/i', $sql ) ) {
				$this->writes[] = strtok( $sql, ' ' );
			}
			$result = parent::query( $query );
			if ( $this->drift_id > 0 && str_contains( $sql, '__fl_youtube' ) ) {
				$id             = $this->drift_id;
				$this->drift_id = 0;
				$this->other->update( $this->version_table, array( 'source_metadata' => '{"fixture":"changed"}' ), array( 'id' => $id ) );
			}
			return $result;
		}
	}
	$inspect = new Editorial_YouTube_Plan_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$inspect->set_prefix( $original->prefix );
	$inspect->version_table = $versions;
	$inspect->other         = $original;
	$plan                   = static function ( int $id ) use ( $users ): array {
		$manifest = editorial_rehearsal_require_success( Free_Library_YouTube_Conversion_Plan::create( array( $id ), $users['admin'] ), 'Native selected plan failed' );
		editorial_rehearsal_assert( 1 === count( $manifest['items'] ) && $id === $manifest['items'][0]['item_id'], 'Plan selected another item.' );
		return $manifest['items'][0];
	};
	$cases                  = 0;
	try {
		$missing          = $seed_item( 'SyntheticOpaque-A ' );
		$exact            = $seed_item( 'SyntheticOpaque-B' );
		$exact_version    = $seed_version(
			$exact,
			'SyntheticOpaque-B',
			array(
				'provider_managed' => 1,
				'source_metadata'  => '{"secret":"fixture-only"}',
			)
		);
		$distinct         = $seed_item( 'SyntheticOpaque-C' );
		$distinct_version = $seed_version( $distinct, 'syntheticopaque-c' );
		$conflict         = $seed_item( 'SyntheticOpaque-D' );
		$seed_version( $conflict, 'SyntheticOpaque-D', array( 'readiness_status' => 'quarantined' ) );
		$alias = $seed_item( 'SyntheticOpaque-E' );
		$seed_version( $alias, 'SyntheticOpaque-E', array( 'source_type' => 'YouTube' ) );
		$empty        = $seed_item( 'undefined' );
		$tab_sentinel = $seed_item( "\tundefined\t" );
		$long         = $seed_item( null );
		$seed_version( $long, str_repeat( '界', 256 ) );
		$authority_cases = array();
		foreach (
			array(
				array(
					'kind'      => 'owned',
					'extra'     => '{"lms_course_id":123,"lms_sync_mode":"owned"}',
					'canonical' => false,
				),
				array(
					'kind'      => 'owned',
					'extra'     => '{"lms_course_id":123,"lms_sync_mode":"owned"}',
					'canonical' => true,
				),
				array(
					'kind'      => 'ambiguous',
					'extra'     => '{"lms_course_id":123}',
					'canonical' => false,
				),
				array(
					'kind'      => 'ambiguous',
					'extra'     => '{"lms_course_id":123}',
					'canonical' => true,
				),
				array(
					'kind'      => 'ambiguous',
					'extra'     => '{"lms_course_id":123,"lms_sync_mode":"unknown"}',
					'canonical' => false,
				),
				array(
					'kind'      => 'standalone',
					'extra'     => null,
					'canonical' => false,
				),
			) as $authority_case
		) {
			$authority_id = $seed_item( 'SyntheticAuthoritySource' );
			editorial_rehearsal_assert(
				1 === $original->update(
					$items,
					array(
						'lms_mode'   => 1,
						'extra_data' => $authority_case['extra'],
					),
					array( 'id' => $authority_id )
				) && '' === $original->last_error,
				'Authority marker seed failed.'
			);
			if ( $authority_case['canonical'] ) {
				$seed_version( $authority_id, 'SyntheticAuthoritySource' );
			}
			$authority_cases[ $authority_id ] = $authority_case['kind'];
		}
		$bounded = $seed_item( 'SyntheticOpaque-G' );
		for ( $i = 0; $i < 101; ++$i ) {
			$seed_version( $bounded, 'SyntheticQuota-' . $i );
		}
		$capacity_ready         = $seed_item( 'SyntheticCapacity-99' );
		$capacity_review        = $seed_item( 'SyntheticCapacity-100' );
		$capacity_exact         = $seed_item( 'SyntheticCapacity-Exact' );
		$capacity_project       = $seed_item( null );
		$capacity_exact_version = 0;
		for ( $i = 0; $i < 100; ++$i ) {
			if ( $i < 99 ) {
				$seed_version( $capacity_ready, 'SyntheticReady-' . $i );
			}
			$seed_version( $capacity_review, 'SyntheticReview-' . $i );
			$exact_id = $seed_version( $capacity_exact, 0 === $i ? 'SyntheticCapacity-Exact' : 'SyntheticExact-' . $i );
			if ( 0 === $i ) {
				$capacity_exact_version = $exact_id;
			}
			$seed_version( $capacity_project, 'SyntheticProject-' . $i );
		}
		$text_legacy  = 'SyntheticCapacity-Bytes';
		$text_winner  = 'SyntheticByteWinner';
		$text_ready   = $seed_item( $text_legacy );
		$text_review  = $seed_item( $text_legacy );
		$text_retain  = $seed_item( 'SyntheticByteRetain' );
		$text_project = $seed_item( null );
		$seed_version( $text_ready, $text_winner, array( 'source_metadata' => str_repeat( 'x', Free_Library_YouTube_Conversion_Plan::MAX_VERSION_TEXT_BYTES - strlen( $text_winner ) - strlen( $text_legacy ) ) ) );
		$seed_version( $text_review, $text_winner, array( 'source_metadata' => str_repeat( 'x', Free_Library_YouTube_Conversion_Plan::MAX_VERSION_TEXT_BYTES - strlen( $text_winner ) - strlen( $text_legacy ) + 1 ) ) );
		$seed_version( $text_retain, 'SyntheticByteRetain', array( 'source_metadata' => str_repeat( 'x', Free_Library_YouTube_Conversion_Plan::MAX_VERSION_TEXT_BYTES - strlen( 'SyntheticByteRetain' ) ) ) );
		$seed_version( $text_project, 'SyntheticByteProject', array( 'source_metadata' => str_repeat( 'x', Free_Library_YouTube_Conversion_Plan::MAX_VERSION_TEXT_BYTES - strlen( 'SyntheticByteProject' ) ) ) );
		$snapshot        = static function () use ( $original, $items, $versions, &$ids ): string {
			return hash(
				'sha256',
				(string) wp_json_encode(
					array(
						$original->get_results( $original->prepare( 'SELECT * FROM %i ORDER BY id', $items ), ARRAY_A ),
						$original->get_results( $original->prepare( 'SELECT * FROM %i ORDER BY id', $versions ), ARRAY_A ),
						$original->get_results( $original->prepare( 'SELECT * FROM %i ORDER BY option_id', $original->options ), ARRAY_A ),
					)
				)
			);
		};
		$before          = $snapshot();
		$GLOBALS['wpdb'] = $inspect;
		$row             = $plan( $missing );
		editorial_rehearsal_assert( 'ready' === $row['state'] && 'backfill_and_retire' === $row['action'] && null === $row['proposal']['youtube_id'] && 'SyntheticOpaque-A ' === $row['preimage']['youtube_id'] && 2 === $row['proposal']['content_revision'], 'Missing identity was normalized or lost.' );
		++$cases;
		$row = $plan( $exact );
		editorial_rehearsal_assert( 'retire' === $row['action'] && $exact_version === $row['proposal']['legacy_attachment_id'] && false === $row['proposal']['create_attachment'], 'Exact managed identity was duplicated.' );
		++$cases;
		$row = $plan( $distinct );
		editorial_rehearsal_assert( 'backfill_and_retire' === $row['action'] && $distinct_version === $row['proposal']['projection_attachment_id'] && null === $row['proposal']['youtube_id'], 'Native case-insensitive SQL confused opaque identity or ordering.' );
		++$cases;
		$row = $plan( $capacity_ready );
		editorial_rehearsal_assert( 'ready' === $row['state'] && true === $row['proposal']['create_attachment'] && 99 === count( $row['preimage']['versions'] ), 'Backfill did not retain its final proof slot.' );
		++$cases;
		$row = $plan( $capacity_review );
		editorial_rehearsal_assert( 'review' === $row['state'] && 'conversion_version_limit' === $row['reason'] && null === $row['action'] && null === $row['preimage'] && null === $row['proposal'], 'Backfill exceeded the post-conversion proof capacity.' );
		++$cases;
		$row = $plan( $capacity_exact );
		editorial_rehearsal_assert( 'ready' === $row['state'] && 'retire' === $row['action'] && false === $row['proposal']['create_attachment'] && $capacity_exact_version === $row['proposal']['legacy_attachment_id'] && 100 === count( $row['preimage']['versions'] ), 'Existing exact identity lost full-capacity proof.' );
		++$cases;
		$row = $plan( $capacity_project );
		editorial_rehearsal_assert( 'ready' === $row['state'] && 'retain' === $row['action'] && false === $row['proposal']['create_attachment'] && 100 === count( $row['preimage']['versions'] ), 'Projection-only plan lost full-capacity proof.' );
		++$cases;
		$row = $plan( $text_ready );
		editorial_rehearsal_assert( 'ready' === $row['state'] && true === $row['proposal']['create_attachment'], 'Backfill did not retain its exact remaining byte budget.' );
		++$cases;
		$row = $plan( $text_review );
		editorial_rehearsal_assert( 'review' === $row['state'] && 'conversion_text_limit' === $row['reason'] && null === $row['action'] && null === $row['preimage'] && null === $row['proposal'], 'Backfill exceeded the post-conversion byte budget.' );
		++$cases;
		$row = $plan( $text_retain );
		editorial_rehearsal_assert( 'ready' === $row['state'] && 'retire' === $row['action'] && false === $row['proposal']['create_attachment'], 'Existing exact identity lost its full byte-budget proof.' );
		++$cases;
		$row = $plan( $text_project );
		editorial_rehearsal_assert( 'ready' === $row['state'] && 'retain' === $row['action'] && false === $row['proposal']['create_attachment'], 'Projection-only plan lost its full byte-budget proof.' );
		++$cases;
		foreach ( array( $conflict, $alias, $bounded ) as $id ) {
			$row = $plan( $id );
			editorial_rehearsal_assert( 'review' === $row['state'] && null === $row['preimage'] && null === $row['proposal'], 'Unreviewed native candidate became actionable.' );
			++$cases;
		}
		$row = $plan( $long );
		editorial_rehearsal_assert( 'ready' === $row['state'] && null === $row['proposal']['youtube_id'], 'Retirement retained an obsolete projection character cap.' );
		++$cases;
		$row = $plan( $empty );
		editorial_rehearsal_assert( 'retire' === $row['action'] && null === $row['proposal']['youtube_id'] && false === $row['proposal']['create_attachment'], 'Invalid legacy sentinel became an attachment.' );
		++$cases;
		$row = $plan( $tab_sentinel );
		editorial_rehearsal_assert( 'backfill_and_retire' === $row['action'] && null === $row['proposal']['youtube_id'] && "\tundefined\t" === $row['preimage']['youtube_id'], 'PHP whitespace normalization replaced native SQL legacy validity.' );
		++$cases;
		foreach ( $authority_cases as $authority_id => $expected_kind ) {
			$authority_row = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id=%d', $items, $authority_id ) );
			editorial_rehearsal_assert( Free_Library_LMS_Projection_Classifier::classify( $authority_row )['kind'] === $expected_kind, 'Authority seed did not have its intended ownership.' );
			$row = $plan( $authority_id );
			if ( 'standalone' === $expected_kind ) {
				editorial_rehearsal_assert( 'ready' === $row['state'] && 'backfill_and_retire' === $row['action'], 'Structural LMS mode incorrectly acquired projection ownership.' );
			} else {
				editorial_rehearsal_assert(
					'denied' === $row['state'] && 'item_authority_denied' === $row['reason'] && null === $row['action'] && null === $row['preimage'] && null === $row['proposal'],
					'Administrator or canonical identity bypassed LMS authority.'
				);
			}
			++$cases;
		}
		editorial_rehearsal_assert( 'missing' === $plan( 999999999 )['state'], 'Missing native item was not explicit.' );
		++$cases;
		editorial_rehearsal_assert( is_wp_error( Free_Library_YouTube_Conversion_Plan::create( array( $missing ), $users['owner'] ) ), 'Ordinary principal gained maintenance authority.' );
		++$cases;
		editorial_rehearsal_assert( $before === $snapshot() && array() === $inspect->writes, 'Read-only plans changed rows/options or opened a transaction.' );
		++$cases;
		$first             = $plan( $exact );
		$inspect->drift_id = $exact_version;
		editorial_rehearsal_assert( is_wp_error( Free_Library_YouTube_Conversion_Plan::create( array( $exact ), $users['admin'] ) ) && array() === $inspect->writes, 'Concurrent metadata drift returned a stale usable plan.' );
		++$cases;
		$second = $plan( $exact );
		editorial_rehearsal_assert( $first['preimage']['versions'][0]['proof'] !== $second['preimage']['versions'][0]['proof'], 'Metadata drift did not change the version proof.' );
		++$cases;
		return array(
			'cases'                         => $cases,
			'real_wpdb'                     => true,
			'database_writes'               => 0,
			'provider_io'                   => false,
			'conversion_implemented'        => false,
			'ownership_authority_cases'     => count( $authority_cases ),
			'native_sql_identity_and_flags' => true,
		);
	} finally {
		$GLOBALS['wpdb'] = $original;
		foreach ( $ids as $id ) {
			$original->delete( $versions, array( 'item_id' => $id ) );
			$original->delete( $items, array( 'id' => $id ) );
		}
	}
}
