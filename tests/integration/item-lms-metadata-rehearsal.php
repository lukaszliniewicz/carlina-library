<?php
/**
 * Native LMS metadata availability witnesses against synthetic WordPress rows.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

/**
 * Prove normalized gateway unavailability remains distinct from clean denial.
 *
 * @param array<string,int> $users Runner-owned synthetic WordPress principals.
 * @return array<string,bool> Bounded witnesses, not installed host evidence.
 */
function filecmd_item_lms_metadata_cases( array $users ): array {
	global $wpdb;

	$database    = $wpdb;
	$actor       = get_current_user_id();
	$suppression = $database->suppress_errors;
	filecmd_assert( $database instanceof wpdb && 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && is_bool( $suppression ) && '' === $database->last_error && false === Free_Library_Transaction_State::is_active( $database ), 'LMS metadata requires the original idle disposable database.' );
	filecmd_assert( ! class_exists( 'IARF_LMS_Library_Gateway', false ) && ! function_exists( 'iarf_user_is_approved' ), 'LMS metadata requires the neutral gateway-absent profile.' );
	$assert_no_legacy = static function (): void {
		foreach ( array( 'IARF_LMS_Publication_Service', 'IARF_LMS_Access_Policy', 'IARF_Course_Service', 'IARF_LMS_Permalink_Service' ) as $legacy_class ) {
			filecmd_assert( ! class_exists( $legacy_class, false ), 'LMS metadata fixture introduced an obsolete authority symbol.' );
		}
	};
	$assert_no_legacy();
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-read-service.php';
	$salt_source = ( new ReflectionFunction( 'wp_salt' ) )->getFileName();
	filecmd_assert( is_string( $salt_source ) && realpath( $salt_source ) === realpath( ABSPATH . WPINC . '/pluggable.php' ), 'Outline rehearsal requires the native Core secure-auth salt owner.' );
	$outline_salt = wp_salt( 'secure_auth' );
	filecmd_assert( is_string( $outline_salt ) && 32 <= strlen( $outline_salt ) && hash_equals( $outline_salt, wp_salt( 'secure_auth' ) ), 'Core outline cursor salt initialization was not stable before the initial census.' );
	$cache         = new ReflectionProperty( Free_Library_LMS_Adapter::class, 'gateway_readiness_cache' );
	$prior_cache   = $cache->getValue();
	$tables        = array(
		'items'              => filecmd_table( 'items' ),
		'terms'              => filecmd_table( 'terms' ),
		'term_relationships' => filecmd_table( 'term_relationships' ),
		'collections'        => filecmd_table( 'collections' ),
		'shared_access'      => filecmd_table( 'shared_access' ),
	);
	$keys          = array(
		'items'              => 'id',
		'terms'              => 'term_id',
		'term_relationships' => 'term_id',
		'collections'        => 'id',
		'shared_access'      => 'id',
	);
	$owned         = array_fill_keys( array_keys( $tables ), array() );
	$image         = static function () use ( $database, $tables, $keys, &$owned ): array {
		$result = array_fill_keys( array_keys( $tables ), array() );
		foreach ( $tables as $logical => $table ) {
			if ( empty( $owned[ $logical ] ) ) {
				continue;
			}
			$sql = $database->prepare( 'SELECT * FROM %i WHERE %i IN (' . implode( ',', array_fill( 0, count( $owned[ $logical ] ), '%d' ) ) . ') ORDER BY %i', array_merge( array( $table, $keys[ $logical ] ), $owned[ $logical ], array( $keys[ $logical ] ) ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Exact owned identifiers and IDs are prepared above for native fixture readback.
			$result[ $logical ] = $database->get_results( $sql, ARRAY_A );
			filecmd_assert( is_array( $result[ $logical ] ) && '' === $database->last_error, 'LMS metadata owned row image failed.' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded native option preimage on the disposable database.
		$result['options'] = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY option_id LIMIT 10001', $database->options ), ARRAY_A );
		filecmd_assert( is_array( $result['options'] ) && 10000 >= count( $result['options'] ) && '' === $database->last_error, 'LMS metadata bounded option image failed.' );
		return $result;
	};
	$before        = $image();
	$mail_before   = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$http_calls    = 0;
	$fixture_prior = null;
	$deny_http     = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden', 'External HTTP is unavailable in this fixture.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX, 0 );
	try {
		wp_set_current_user( $users['generic'] );
		filecmd_assert( get_current_user_id() === $users['generic'] && $users['generic'] !== $users['owner'] && Free_Library_Membership_Adapter::current_user_has_member_access() && ! free_library_is_editor_or_admin(), 'LMS metadata principal must be an approved non-editor distinct from the child owner.' );
		$token            = bin2hex( random_bytes( 6 ) );
		$parent           = filecmd_item( 'lms-metadata-parent-' . $token, $users['generic'], 'publish', 'public' );
		$owned['items'][] = $parent;
		$child            = filecmd_item( 'lms-metadata-child-' . $token, $users['owner'], 'publish', 'private' );
		$owned['items'][] = $child;
		$marker           = wp_json_encode(
			array(
				'lms_course_id'   => 901,
				'lms_sync_mode'   => 'owned',
				'lms_entity_type' => 'course',
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked exact native synthetic child setup.
		$updated = $database->update(
			$tables['items'],
			array(
				'parent_id'   => $parent,
				'is_unlisted' => 1,
				'lms_mode'    => 1,
				'extra_data'  => $marker,
			),
			array( 'id' => $child )
		);
		filecmd_assert( 1 === $updated && '' === $database->last_error, 'LMS metadata native owned child setup failed.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked exact native synthetic type setup.
		$inserted = $database->insert(
			$tables['terms'],
			array(
				'taxonomy'          => 'type',
				'name'              => 'LMS metadata unit',
				'slug'              => 'lms-metadata-unit-' . $token,
				'parent'            => 0,
				'logical_archetype' => 'unit',
				'media_type'        => 'document',
			)
		);
		$term     = (int) $database->insert_id;
		if ( 1 === $inserted && 0 < $term ) {
			$owned['terms'][]              = $term;
			$owned['term_relationships'][] = $term;
		}
		filecmd_assert( 1 === $inserted && 0 < $term && '' === $database->last_error, 'LMS metadata native unit type seed failed.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked exact native synthetic type membership.
		$inserted = $database->insert(
			$tables['term_relationships'],
			array(
				'item_id' => $child,
				'term_id' => $term,
			)
		);
		filecmd_assert( 1 === $inserted && '' === $database->last_error, 'LMS metadata native unit relation seed failed.' );
		$orphan           = filecmd_item( 'orphan-draft-' . $token, 0, 'draft', 'public' );
		$owned['items'][] = $orphan;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked exact synthetic orphan-draft description setup.
		$updated = $database->update( $tables['items'], array( 'description' => 'orphan-draft-canary-' . $token ), array( 'id' => $orphan ) );
		filecmd_assert( 1 === $updated && '' === $database->last_error, 'Ordinary orphan draft canary setup failed.' );
		$orphan_preimage = filecmd_row( $tables['items'], $orphan );
		filecmd_assert( 0 === (int) $orphan_preimage['author_id'] && 'draft' === $orphan_preimage['status'] && 'public' === $orphan_preimage['visibility'] && 0 === (int) $orphan_preimage['parent_id'] && 0 === (int) $orphan_preimage['lms_mode'], 'Ordinary orphan draft seed did not retain its explicit status, owner and leaf facts.' );
		$collection_secret = 'zero-collection-secret-' . $token;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked exact private collection with the deliberately retained zero-owner preimage.
		$inserted      = $database->insert(
			$tables['collections'],
			array(
				'bp_group_id'   => 0,
				'parent_id'     => 0,
				'term_id'       => 0,
				'title'         => 'Zero identity collection',
				'slug'          => 'zero-collection-' . $token,
				'description'   => '',
				'display_mode'  => 'items',
				'author_id'     => 0,
				'visibility'    => 'private',
				'sharing_token' => $collection_secret,
				'date_created'  => '2026-11-01 12:00:00',
				'date_modified' => '2026-11-01 12:00:00',
			)
		);
		$collection_id = (int) $database->insert_id;
		if ( 1 === $inserted && 0 < $collection_id ) {
			$owned['collections'][] = $collection_id;
		}
		filecmd_assert( 1 === $inserted && 0 < $collection_id && '' === $database->last_error, 'Native schema refused the explicit zero-owner collection fixture.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Native schema must admit this exact malformed zero-recipient row without fixture schema changes.
		$inserted      = $database->insert(
			$tables['shared_access'],
			array(
				'entity_type' => 'collection',
				'entity_id'   => $collection_id,
				'user_id'     => 0,
				'date_shared' => '2026-11-01 12:00:00',
			)
		);
		$zero_grant_id = (int) $database->insert_id;
		if ( 1 === $inserted && 0 < $zero_grant_id ) {
			$owned['shared_access'][] = $zero_grant_id;
		}
		filecmd_assert( 1 === $inserted && 0 < $zero_grant_id && '' === $database->last_error, 'Native schema refused the explicit zero-recipient collection grant fixture.' );
		$zero_collection_preimage = filecmd_row( $tables['collections'], $collection_id );
		$zero_grant_preimage      = filecmd_row( $tables['shared_access'], $zero_grant_id );
		$shared_access_reads      = 0;
		$row                      = filecmd_row( $tables['items'], $child );
		$expected                 = $image();
		$service                  = new Free_Library_Item_Read_Service();
		$retired_table            = filecmd_table( 'shared_access' );
		$run                      = static function ( callable $read, string $label, ?int $principal = null ) use ( $database, $users, $suppression, $image, &$expected, &$http_calls, $mail_before, $assert_no_legacy, $retired_table, &$shared_access_reads ) {
			$principal = null === $principal ? $users['generic'] : $principal;
			filecmd_assert( $GLOBALS['wpdb'] === $database && get_current_user_id() === $principal && $database->suppress_errors === $suppression && false === Free_Library_Transaction_State::is_active( $database ), 'LMS metadata read lost its original session before execution: ' . $label );
			$writes              = 0;
			$retired_grants      = 0;
			$shared_access_reads = 0;
			$watch               = static function ( string $sql ) use ( &$writes, &$retired_grants, $retired_table, &$shared_access_reads ): string {
				if ( 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET|LOCK|UNLOCK)\b/i', $sql ) ) {
					++$writes;
				}
				$normalized = preg_replace( '/\s+/', ' ', str_replace( '`', '', trim( $sql ) ) );
				if ( is_string( $normalized ) && str_starts_with( strtoupper( $normalized ), 'SELECT ' ) && 1 === preg_match( '/\b(?:FROM|JOIN) ' . preg_quote( $retired_table, '/' ) . '(?:\s|$)/i', $normalized ) ) {
					++$shared_access_reads;
				}
				if ( is_string( $normalized ) && 1 === preg_match( '/\ASELECT 1 FROM ' . preg_quote( $retired_table, '/' ) . ' WHERE entity_type\s*=\s*[\x27\x22]item[\x27\x22](?:\s|$)/i', $normalized ) && 0 === preg_match( '/\bLIMIT\b/i', $normalized ) ) {
					++$retired_grants;
				}
				return $sql;
			};
			add_filter( 'query', $watch, PHP_INT_MIN );
			try {
				$result = $read();
			} finally {
				remove_filter( 'query', $watch, PHP_INT_MIN );
			}
			filecmd_assert( 0 === $retired_grants, 'LMS metadata actual read invoked the retired auxiliary private grant query: ' . $label );
			filecmd_assert( 0 === $writes && 0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before && $GLOBALS['wpdb'] === $database && get_current_user_id() === $principal && $database->suppress_errors === $suppression && false === Free_Library_Transaction_State::is_active( $database ), 'LMS metadata read attempted effects or changed its original context: ' . $label );
			filecmd_assert( $expected === $image(), 'LMS metadata read changed complete owned rows or options: ' . $label );
			$assert_no_legacy();
			if ( class_exists( 'IARF_LMS_Library_Gateway', false ) ) {
				foreach ( IARF_LMS_Library_Gateway::$calls as $call ) {
					filecmd_assert( true === $call['valid'], 'Synthetic LMS gateway received a non-explicit or changed authorization principal.' );
				}
			}
			return $result;
		};
		$assert_error             = static function ( $response, string $code, int $status, string $label ) use ( $token ): void {
			filecmd_assert(
				$response instanceof WP_Error && array(
					'error_code' => $code,
					'status'     => $status,
				) === filecmd_error( $response ) && array( 'status' => $status ) === $response->get_error_data() && array( $code ) === $response->get_error_codes(),
				'LMS metadata returned partial data or changed its finite error: ' . $label
			);
			$public = rest_convert_error_to_response( $response )->get_data();
			$json   = wp_json_encode( $public );
			filecmd_assert( array( 'code', 'message', 'data' ) === array_keys( $public ) && is_string( $json ) && ! str_contains( $json, $token ) && 0 === preg_match( '/"(?:id|title|structure|versions|assets)"\s*:/', $json ), 'LMS metadata error exposed a partial projection: ' . $label );
		};
		$assert_outline           = static function ( $page, int $parent_id, array $ids = array() ): void {
			filecmd_assert( is_array( $page ) && array( 'schema', 'parent_id', 'items', 'next_cursor' ) === array_keys( $page ) && 'free-library.item-outline.v1' === $page['schema'] && $parent_id === $page['parent_id'] && is_array( $page['items'] ) && array_column( $page['items'], 'id' ) === $ids && null === $page['next_cursor'], 'LMS outline changed its exact envelope, parent or admitted child set.' );
			foreach ( $page['items'] as $node ) {
				filecmd_assert( array( 'id', 'title', 'slug', 'type_name', 'type_slug', 'kind', 'hierarchy_included' ) === array_keys( $node ) && 'structure' === $node['kind'] && false === $node['hierarchy_included'], 'LMS outline lost its structural unit or exposed an enriched child envelope.' );
			}
		};
		$assert_policy            = static function ( bool $allowed, string $reason, string $label ) use ( $run, $users, &$row ): void {
			foreach ( array( null, $users['generic'] ) as $principal ) {
				$decision = $run( static fn() => Free_Library_Policy_Service::decide_item_metadata_view( $row, '', $principal ), $label . '_metadata' );
				filecmd_assert( is_array( $decision ) && ( $decision['allowed'] ?? null ) === $allowed && ( $decision['reason']['code'] ?? null ) === $reason, 'LMS metadata policy changed its native bool or availability reason: ' . $label );
			}
			filecmd_assert( $allowed === $run( static fn() => Free_Library_Policy_Service::allows_legacy_item_access( $row ), $label . '_legacy' ), 'LMS legacy boolean access changed: ' . $label );
		};
		$assert_unavailable       = static function ( string $label ) use ( $assert_policy, $assert_error, $run, $service, $child, $parent ): void {
			$assert_policy( false, 'legacy_item_metadata_unavailable', $label );
			$assert_error( $run( static fn() => $service->get_item( $child ), $label . '_child' ), 'catalogue_unavailable', 503, $label );
			$assert_error( $run( static fn() => $service->get_item_media_context( $child ), $label . '_context' ), 'catalogue_unavailable', 503, $label );
			$assert_error( $run( static fn() => $service->get_item( $parent ), $label . '_parent' ), 'catalogue_unavailable', 503, $label );
			$assert_error( $run( static fn() => $service->get_item_outline( $child ), $label . '_outline_child' ), 'catalogue_unavailable', 503, $label );
			$assert_error( $run( static fn() => $service->get_item_outline( $parent ), $label . '_outline_parent' ), 'catalogue_unavailable', 503, $label );
			$context = $run( static fn() => $service->get_item_media_context( $parent ), $label . '_plain_context' );
			filecmd_assert( is_array( $context ) && (int) ( $context['id'] ?? 0 ) === $parent, 'Plain root-media context traversed unavailable LMS child hierarchy.' );
		};
		$assert_unavailable( 'gateway_absent' );
		$collection_row = $zero_collection_preimage;
		wp_set_current_user( 0 );
		try {
			foreach ( array( array(), array( 'principal_id' => 0 ) ) as $context ) {
				$decision = $run( static fn() => Free_Library_Policy_Service::decide_collection_metadata_view( $collection_row, '', $context ), 'zero_collection_owner', 0 );
				filecmd_assert( false === ( $decision['allowed'] ?? null ) && 'legacy_collection_metadata_denied' === ( $decision['reason']['code'] ?? null ) && 0 === $shared_access_reads, 'Anonymous zero ownership granted private collection metadata or queried named grants.' );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked positive other-owner setup while preserving the exact zero-recipient grant.
			$updated = $database->update( $tables['collections'], array( 'author_id' => $users['owner'] ), array( 'id' => $collection_id ) );
			filecmd_assert( 1 === $updated && '' === $database->last_error, 'Zero-recipient collection control owner setup failed.' );
			$collection_row = filecmd_row( $tables['collections'], $collection_id );
			$expected       = $image();
			foreach ( array( array(), array( 'principal_id' => 0 ) ) as $context ) {
				$decision = $run( static fn() => Free_Library_Policy_Service::decide_collection_metadata_view( $collection_row, '', $context ), 'zero_collection_recipient', 0 );
				filecmd_assert( false === ( $decision['allowed'] ?? null ) && 'legacy_collection_metadata_denied' === ( $decision['reason']['code'] ?? null ) && 0 === $shared_access_reads, 'Anonymous zero-recipient row granted private collection metadata or caused a named-grant read.' );
			}
			$decision = $run( static fn() => Free_Library_Policy_Service::decide_collection_metadata_view( $collection_row, $collection_secret ), 'anonymous_collection_secret', 0 );
			filecmd_assert( true === ( $decision['allowed'] ?? null ) && 'legacy_collection_metadata_allowed' === ( $decision['reason']['code'] ?? null ) && 0 === $shared_access_reads, 'Exact anonymous collection secret lost admission or queried named grants.' );
			wp_set_current_user( $users['generic'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked temporary real positive recipient on the same exact owned grant row.
			$updated = $database->update( $tables['shared_access'], array( 'user_id' => $users['generic'] ), array( 'id' => $zero_grant_id ) );
			filecmd_assert( 1 === $updated && '' === $database->last_error, 'Positive collection recipient setup failed.' );
			$expected = $image();
			$decision = $run( static fn() => Free_Library_Policy_Service::decide_collection_metadata_view( $collection_row, '', array( 'principal_id' => $users['generic'] ) ), 'positive_collection_recipient' );
			filecmd_assert( true === ( $decision['allowed'] ?? null ) && 'legacy_collection_metadata_allowed' === ( $decision['reason']['code'] ?? null ) && 1 === $shared_access_reads, 'Positive collection recipient lost its actual native named-grant admission.' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore the malformed zero-recipient row before proving positive ownership.
			$updated = $database->update( $tables['shared_access'], array( 'user_id' => 0 ), array( 'id' => $zero_grant_id ) );
			filecmd_assert( 1 === $updated && '' === $database->last_error && filecmd_row( $tables['shared_access'], $zero_grant_id ) === $zero_grant_preimage, 'Zero-recipient grant preimage was not restored for ownership control.' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked positive current collection owner setup.
			$updated = $database->update( $tables['collections'], array( 'author_id' => $users['generic'] ), array( 'id' => $collection_id ) );
			filecmd_assert( 1 === $updated && '' === $database->last_error, 'Positive collection owner setup failed.' );
			$collection_row = filecmd_row( $tables['collections'], $collection_id );
			$expected       = $image();
			$decision       = $run(
				static fn() => Free_Library_Policy_Service::decide_collection_metadata_view(
					$collection_row,
					'',
					array(
						'principal_id'            => $users['generic'],
						'skip_direct_grant_query' => true,
					)
				),
				'positive_collection_owner'
			);
			filecmd_assert( true === ( $decision['allowed'] ?? null ) && 'legacy_collection_metadata_allowed' === ( $decision['reason']['code'] ?? null ) && 0 === $shared_access_reads, 'Positive collection ownership lost its query-free skip-grant admission.' );
		} finally {
			wp_set_current_user( $users['generic'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Retain the exact malformed zero-recipient preimage until owned fixture cleanup.
			$updated = $database->update( $tables['shared_access'], array( 'user_id' => $zero_grant_preimage['user_id'] ), array( 'id' => $zero_grant_id ) );
			filecmd_assert( in_array( $updated, array( 0, 1 ), true ) && '' === $database->last_error && filecmd_row( $tables['shared_access'], $zero_grant_id ) === $zero_grant_preimage, 'Collection grant controls did not restore the complete zero-recipient preimage.' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore the exact zero-owner collection preimage and no unrelated fields.
			$updated = $database->update( $tables['collections'], array( 'author_id' => $zero_collection_preimage['author_id'] ), array( 'id' => $collection_id ) );
			filecmd_assert( in_array( $updated, array( 0, 1 ), true ) && '' === $database->last_error && filecmd_row( $tables['collections'], $collection_id ) === $zero_collection_preimage, 'Collection metadata controls did not restore the complete zero-owner preimage.' );
			$expected = $image();
		}
		$root_methods = array( 'get_item', 'get_item_root', 'get_item_media_context' );
		wp_set_current_user( 0 );
		try {
			foreach ( $root_methods as $method ) {
				$assert_error( $run( static fn() => $service->{$method}( $orphan ), 'orphan_draft_' . $method, 0 ), 'rest_forbidden', 403, 'orphan_draft_' . $method );
			}
			$assert_error( $run( static fn() => $service->get_item_outline( $orphan ), 'orphan_draft_outline', 0 ), 'rest_forbidden', 403, 'orphan_draft_outline' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked exact synthetic published orphan positive control.
			$updated = $database->update( $tables['items'], array( 'status' => 'publish' ), array( 'id' => $orphan ) );
			filecmd_assert( 1 === $updated && '' === $database->last_error, 'Published ordinary orphan positive control setup failed.' );
			$expected = $image();
			foreach ( $root_methods as $method ) {
				$result = $run( static fn() => $service->{$method}( $orphan ), 'published_orphan_' . $method, 0 );
				filecmd_assert( is_array( $result ) && (int) ( $result['id'] ?? 0 ) === $orphan, 'Published public orphan lost ordinary anonymous admission.' );
			}
			$assert_outline( $run( static fn() => $service->get_item_outline( $orphan ), 'published_orphan_outline', 0 ), $orphan );
			wp_set_current_user( $users['generic'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked exact synthetic positive-principal draft owner control.
			$updated = $database->update(
				$tables['items'],
				array(
					'status'    => 'draft',
					'author_id' => $users['generic'],
				),
				array( 'id' => $orphan )
			);
			filecmd_assert( 1 === $updated && '' === $database->last_error, 'Positive-principal ordinary draft setup failed.' );
			$expected = $image();
			foreach ( $root_methods as $method ) {
				$result = $run( static fn() => $service->{$method}( $orphan ), 'owned_draft_' . $method );
				filecmd_assert( is_array( $result ) && (int) ( $result['id'] ?? 0 ) === $orphan, 'A positive current owner lost ordinary draft admission.' );
			}
			$assert_outline( $run( static fn() => $service->get_item_outline( $orphan ), 'owned_draft_outline' ), $orphan );
		} finally {
			wp_set_current_user( $users['generic'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore only exact changed fields; zero is valid only with the complete original row proved below.
			$updated = $database->update(
				$tables['items'],
				array(
					'status'    => $orphan_preimage['status'],
					'author_id' => $orphan_preimage['author_id'],
				),
				array( 'id' => $orphan )
			);
			filecmd_assert( in_array( $updated, array( 0, 1 ), true ) && '' === $database->last_error && filecmd_row( $tables['items'], $orphan ) === $orphan_preimage, 'Ordinary orphan controls failed complete preimage restoration.' );
			$expected = $image();
		}
		wp_set_current_user( 0 );
		try {
			$assert_error( $run( static fn() => $service->get_item( $child ), 'absent_anonymous_child', 0 ), 'rest_item_not_found', 404, 'absent_anonymous_child' );
			$assert_error( $run( static fn() => $service->get_item_media_context( $child ), 'absent_anonymous_context', 0 ), 'rest_item_not_found', 404, 'absent_anonymous_context' );
			$assert_error( $run( static fn() => $service->get_item_outline( $child ), 'absent_anonymous_outline', 0 ), 'rest_item_not_found', 404, 'absent_anonymous_outline' );
			$published_preimage = filecmd_row( $tables['items'], $child );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked exact synthetic unpublished-root admission control.
			$updated = $database->update( $tables['items'], array( 'status' => 'draft' ), array( 'id' => $child ) );
			filecmd_assert( 1 === $updated && '' === $database->last_error, 'Anonymous draft concealment setup failed.' );
			$expected = $image();
			try {
				$assert_error( $run( static fn() => $service->get_item( $child ), 'absent_anonymous_draft', 0 ), 'rest_item_not_found', 404, 'absent_anonymous_draft' );
				$assert_error( $run( static fn() => $service->get_item_media_context( $child ), 'absent_anonymous_draft_context', 0 ), 'rest_item_not_found', 404, 'absent_anonymous_draft_context' );
				$assert_error( $run( static fn() => $service->get_item_outline( $child ), 'absent_anonymous_draft_outline', 0 ), 'rest_item_not_found', 404, 'absent_anonymous_draft_outline' );
			} finally {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore the exact synthetic published preimage.
				$updated = $database->update( $tables['items'], array( 'status' => $published_preimage['status'] ), array( 'id' => $child ) );
				filecmd_assert( 1 === $updated && '' === $database->last_error && filecmd_row( $tables['items'], $child ) === $published_preimage, 'Anonymous draft concealment failed exact restoration.' );
				$expected = $image();
			}
		} finally {
			wp_set_current_user( $users['generic'] );
		}

		require_once __DIR__ . '/class-iarf-lms-library-gateway.php';
		$fixture_prior                          = array( IARF_LMS_Library_Gateway::$state, IARF_LMS_Library_Gateway::$principal_id, IARF_LMS_Library_Gateway::$calls, IARF_LMS_Library_Gateway::$readiness_calls );
		IARF_LMS_Library_Gateway::$principal_id = $users['generic'];
		foreach ( array( 'ready', 'deny', 'unready', 'readiness_throw', 'authorization_throw', 'malformed_authorization' ) as $state ) {
			IARF_LMS_Library_Gateway::$state = $state;
			// Simulate separate requests by resetting only the request-stable readiness cache.
			$cache->setValue( null, null );
			$readiness_before = IARF_LMS_Library_Gateway::$readiness_calls;
			$calls_before     = count( IARF_LMS_Library_Gateway::$calls );
			if ( 'ready' === $state ) {
				$assert_policy( true, 'legacy_item_metadata_allowed', $state );
				foreach ( array( $run( static fn() => $service->get_item( $child ), 'ready_child' ), $run( static fn() => $service->get_item_media_context( $child ), 'ready_context' ) ) as $result ) {
					filecmd_assert( is_array( $result ) && (int) ( $result['id'] ?? 0 ) === $child, 'Healthy synthetic LMS authority lost its exact native child identity.' );
				}
				$result = $run( static fn() => $service->get_item( $parent ), 'ready_parent' );
				filecmd_assert( is_array( $result ) && (int) ( $result['id'] ?? 0 ) === $parent && array( $child ) === array_map( 'intval', wp_list_pluck( $result['structure'] ?? array(), 'id' ) ), 'Healthy synthetic LMS child was not represented in native parent structure.' );
				$assert_outline( $run( static fn() => $service->get_item_outline( $child ), 'ready_child_outline' ), $child );
				$assert_outline( $run( static fn() => $service->get_item_outline( $parent ), 'ready_parent_outline' ), $parent, array( $child ) );
				$ready_child_preimage = filecmd_row( $tables['items'], $child );
				$ready_request_prior  = array(
					'principal' => IARF_LMS_Library_Gateway::$principal_id,
					'cache'     => $cache->getValue(),
				);
				try {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked exact synthetic owned-LMS orphan draft setup.
					$updated = $database->update(
						$tables['items'],
						array(
							'author_id' => 0,
							'status'    => 'draft',
						),
						array( 'id' => $child )
					);
					filecmd_assert( 1 === $updated && '' === $database->last_error, 'Ready LMS orphan draft setup failed.' );
					$draft_projection = filecmd_row( $tables['items'], $child );
					$expected         = $image();
					wp_set_current_user( 0 );
					IARF_LMS_Library_Gateway::$principal_id = 0;
					$cache->setValue( null, null );
					$decision = $run( static fn() => Free_Library_Policy_Service::decide_item_metadata_view( $draft_projection, '', 0 ), 'ready_orphan_draft_metadata', 0 );
					filecmd_assert( true === ( $decision['allowed'] ?? null ) && 'legacy_item_metadata_allowed' === ( $decision['reason']['code'] ?? null ), 'Ready real-adapter anonymous metadata allow contradicts the owned-LMS status control.' );
					$calls_after_metadata = count( IARF_LMS_Library_Gateway::$calls );
					foreach ( $root_methods as $method ) {
						$assert_error( $run( static fn() => $service->{$method}( $child ), 'ready_orphan_draft_' . $method, 0 ), 'rest_item_not_found', 404, 'ready_orphan_draft_' . $method );
					}
					$assert_error( $run( static fn() => $service->get_item_outline( $child ), 'ready_orphan_draft_outline', 0 ), 'rest_item_not_found', 404, 'ready_orphan_draft_outline' );
					filecmd_assert( count( IARF_LMS_Library_Gateway::$calls ) === $calls_after_metadata, 'Owned-LMS orphan draft status refusal reached gateway authorization.' );
				} finally {
					wp_set_current_user( $users['generic'] );
					IARF_LMS_Library_Gateway::$principal_id = $ready_request_prior['principal'];
					$cache->setValue( null, $ready_request_prior['cache'] );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore only exact changed fields and prove the complete owned child preimage.
					$updated = $database->update(
						$tables['items'],
						array(
							'author_id' => $ready_child_preimage['author_id'],
							'status'    => $ready_child_preimage['status'],
						),
						array( 'id' => $child )
					);
					filecmd_assert( in_array( $updated, array( 0, 1 ), true ) && '' === $database->last_error && filecmd_row( $tables['items'], $child ) === $ready_child_preimage && $cache->getValue() === $ready_request_prior['cache'], 'Ready LMS orphan draft failed exact row, principal or request-cache restoration.' );
					$expected = $image();
				}
			} elseif ( 'deny' === $state ) {
				$assert_policy( false, 'legacy_item_metadata_denied', $state );
				$assert_error( $run( static fn() => $service->get_item( $child ), 'deny_child' ), 'rest_forbidden', 403, $state );
				$assert_error( $run( static fn() => $service->get_item_outline( $child ), 'deny_child_outline' ), 'rest_forbidden', 403, $state );
				$assert_outline( $run( static fn() => $service->get_item_outline( $parent ), 'deny_parent_outline' ), $parent );
				$result = $run( static fn() => $service->get_item( $parent ), 'deny_parent' );
				filecmd_assert( is_array( $result ) && (int) ( $result['id'] ?? 0 ) === $parent && array() === ( $result['structure'] ?? null ) && array() === ( $result['auxiliary'] ?? null ), 'Clean synthetic LMS denial became parent failure or a partial outline.' );
				$deny_request_prior = array(
					'principal' => IARF_LMS_Library_Gateway::$principal_id,
					'cache'     => $cache->getValue(),
				);
				wp_set_current_user( 0 );
				IARF_LMS_Library_Gateway::$principal_id = 0;
				$cache->setValue( null, null );
				try {
					foreach ( array( null, 0 ) as $anonymous_principal ) {
						$decision = $run( static fn() => Free_Library_Policy_Service::decide_item_metadata_view( $row, '', $anonymous_principal ), 'deny_anonymous_metadata', 0 );
						filecmd_assert( false === ( $decision['allowed'] ?? null ) && 'legacy_item_metadata_denied' === ( $decision['reason']['code'] ?? null ), 'Anonymous private LMS denial was not a clean canonical metadata decision.' );
					}
					$assert_error( $run( static fn() => $service->get_item( $child ), 'deny_anonymous_child', 0 ), 'rest_item_not_found', 404, 'deny_anonymous_child' );
					$assert_error( $run( static fn() => $service->get_item_media_context( $child ), 'deny_anonymous_context', 0 ), 'rest_item_not_found', 404, 'deny_anonymous_context' );
					$assert_error( $run( static fn() => $service->get_item_outline( $child ), 'deny_anonymous_outline', 0 ), 'rest_item_not_found', 404, 'deny_anonymous_outline' );
				} finally {
					IARF_LMS_Library_Gateway::$principal_id = $deny_request_prior['principal'];
					$cache->setValue( null, $deny_request_prior['cache'] );
					wp_set_current_user( $users['generic'] );
					filecmd_assert( $cache->getValue() === $deny_request_prior['cache'], 'Anonymous clean-deny request failed exact readiness-cache restoration.' );
				}
			} else {
				$assert_unavailable( $state );
			}
			filecmd_assert( IARF_LMS_Library_Gateway::$readiness_calls > $readiness_before, 'Synthetic request did not reach the real adapter readiness boundary.' );
			filecmd_assert( in_array( $state, array( 'unready', 'readiness_throw' ), true ) ? count( IARF_LMS_Library_Gateway::$calls ) === $calls_before : count( IARF_LMS_Library_Gateway::$calls ) > $calls_before, 'Synthetic LMS state bypassed its expected real adapter boundary.' );
		}

		$owned_preimage   = $row;
		$ambiguous_marker = wp_json_encode(
			array(
				'lms_course_id'   => 901,
				'lms_entity_type' => 'course',
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked exact native ambiguity control on the owned child.
		$updated = $database->update( $tables['items'], array( 'extra_data' => $ambiguous_marker ), array( 'id' => $child ) );
		filecmd_assert( 1 === $updated && '' === $database->last_error, 'LMS ambiguous marker control setup failed.' );
		try {
			$row                    = filecmd_row( $tables['items'], $child );
			$expected               = $image();
			$ambiguous_calls_before = count( IARF_LMS_Library_Gateway::$calls );
			$assert_policy( false, 'legacy_item_metadata_denied', 'ambiguous_marker' );
			$ambiguous_request_prior = array(
				'principal' => IARF_LMS_Library_Gateway::$principal_id,
				'cache'     => $cache->getValue(),
			);
			wp_set_current_user( 0 );
			IARF_LMS_Library_Gateway::$principal_id = 0;
			$cache->setValue( null, null );
			try {
				foreach ( array( null, 0 ) as $anonymous_principal ) {
					$decision = $run( static fn() => Free_Library_Policy_Service::decide_item_metadata_view( $row, '', $anonymous_principal ), 'ambiguous_anonymous_metadata', 0 );
					filecmd_assert( false === ( $decision['allowed'] ?? null ) && 'legacy_item_metadata_denied' === ( $decision['reason']['code'] ?? null ), 'Anonymous ambiguous LMS ownership changed its clean canonical metadata denial.' );
				}
				$assert_error( $run( static fn() => $service->get_item( $child ), 'ambiguous_anonymous_child', 0 ), 'rest_item_not_found', 404, 'ambiguous_anonymous_child' );
				$assert_error( $run( static fn() => $service->get_item_media_context( $child ), 'ambiguous_anonymous_context', 0 ), 'rest_item_not_found', 404, 'ambiguous_anonymous_context' );
				$assert_error( $run( static fn() => $service->get_item_outline( $child ), 'ambiguous_anonymous_outline', 0 ), 'rest_item_not_found', 404, 'ambiguous_anonymous_outline' );
				filecmd_assert( count( IARF_LMS_Library_Gateway::$calls ) === $ambiguous_calls_before, 'Ambiguous LMS ownership invoked gateway authorization.' );
			} finally {
				IARF_LMS_Library_Gateway::$principal_id = $ambiguous_request_prior['principal'];
				$cache->setValue( null, $ambiguous_request_prior['cache'] );
				wp_set_current_user( $users['generic'] );
				filecmd_assert( $cache->getValue() === $ambiguous_request_prior['cache'], 'Anonymous ambiguity request failed exact readiness-cache restoration.' );
			}
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked exact restoration of the owned marker preimage.
			$updated = $database->update( $tables['items'], array( 'extra_data' => $owned_preimage['extra_data'] ), array( 'id' => $child ) );
			filecmd_assert( 1 === $updated && '' === $database->last_error && filecmd_row( $tables['items'], $child ) === $owned_preimage, 'LMS ambiguity control did not restore its exact native preimage.' );
			$row      = $owned_preimage;
			$expected = $image();
		}
		return array(
			'gateway_absent'                => true,
			'absent_anonymous_concealment'  => true,
			'ready'                         => true,
			'clean_deny'                    => true,
			'unready'                       => true,
			'readiness_throw'               => true,
			'authorization_throw'           => true,
			'malformed_authorization'       => true,
			'ambiguous_marker'              => true,
			'synthetic_request_cache_reset' => true,
			'private_owned_gateway_allow'   => true,
			'retired_private_grant_absent'  => true,
			'anonymous_private_deny'        => true,
			'anonymous_private_ambiguous'   => true,
			'ordinary_orphan_draft_denied'  => true,
			'published_orphan_admitted'     => true,
			'positive_owner_draft_admitted' => true,
			'owned_orphan_status_concealed' => true,
			'zero_collection_owner_denied'  => true,
			'zero_collection_grant_denied'  => true,
			'anonymous_secret_preserved'    => true,
			'positive_recipient_preserved'  => true,
			'positive_owner_preserved'      => true,
			'outline_lms_authority'         => true,
			'outline_root_status'           => true,
		);
	} finally {
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		$cache->setValue( null, $prior_cache );
		if ( is_array( $fixture_prior ) ) {
			list( IARF_LMS_Library_Gateway::$state, IARF_LMS_Library_Gateway::$principal_id, IARF_LMS_Library_Gateway::$calls, IARF_LMS_Library_Gateway::$readiness_calls ) = $fixture_prior;
		}
		foreach ( array( 'shared_access', 'collections', 'term_relationships', 'terms', 'items' ) as $logical ) {
			foreach ( $owned[ $logical ] as $id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only exact fixture-owned synthetic rows and prove their absence below.
				$deleted = $database->delete( $tables[ $logical ], array( $keys[ $logical ] => $id ) );
				filecmd_assert( is_int( $deleted ) && in_array( $deleted, array( 0, 1 ), true ) && '' === $database->last_error, 'LMS metadata owned seed cleanup was not acknowledged.' );
			}
		}
		wp_set_current_user( $actor );
		$database->suppress_errors( $suppression );
		filecmd_assert( $before === $image() && $GLOBALS['wpdb'] === $database && get_current_user_id() === $actor && $database->suppress_errors === $suppression && false === Free_Library_Transaction_State::is_active( $database ) && $cache->getValue() === $prior_cache, 'LMS metadata cleanup did not restore exact owned absence, options, cache and caller context.' );
		$assert_no_legacy();
	}
}
