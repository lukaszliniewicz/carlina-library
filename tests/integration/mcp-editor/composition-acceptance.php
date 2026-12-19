<?php
/**
 * Actual BuddyPress/host composition through Library OAuth and signed bytes.
 *
 * @package FreeLibrary
 *
 * Computed expectations deliberately precede observed results in assertions.
 *
 * phpcs:disable WordPress.PHP.YodaConditions.NotYoda
 */

use WpMcpConnect\Contracts\PublicClientV1;
use WpMcpConnect\WordPress\Plugin as ConnectPlugin;

define( 'MCP_EDITOR_OAUTH_HELPERS_ONLY', true );
require __DIR__ . '/oauth-acceptance.php';

/**
 * Read one committed fixture record, bypassing request-local caches.
 *
 * @param string $suffix Owned table suffix.
 * @param int    $id Exact primary key.
 * @return array<string,mixed>
 * @throws RuntimeException When the fixture row is missing.
 */
function mcp_editor_composition_row( $suffix, $id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh acceptance read of the isolated database.
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . $suffix, $id ), ARRAY_A );
	if ( ! is_array( $row ) || '' !== $wpdb->last_error ) {
		throw new RuntimeException( 'Composition fixture row is unavailable.' );
	}
	return $row;
}

/**
 * Read the current HTTP media probe without reusing a CLI option cache.
 *
 * @return array<string,mixed> Latest observed media dispatch state.
 */
function mcp_editor_composition_media_probe() {
	wp_cache_delete( 'mcp_editor_oauth_media_actor_probe', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	$probe = get_option( 'mcp_editor_oauth_media_actor_probe', array() );
	return is_array( $probe ) ? $probe : array();
}

/**
 * Insert synthetic state through the actual installed schema.
 *
 * @param string              $suffix Owned table suffix.
 * @param array<string,mixed> $row Synthetic row fields.
 * @return int Actual inserted identity.
 * @throws RuntimeException When insertion fails.
 */
function mcp_editor_composition_insert( $suffix, array $row ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bounded synthetic setup, never a production database.
	if ( 1 !== $wpdb->insert( $wpdb->prefix . $suffix, $row ) ) {
		throw new RuntimeException( 'Composition fixture row could not be inserted.' );
	}
	return (int) $wpdb->insert_id;
}

/**
 * Change only named fixture authority inputs between real HTTPS requests.
 *
 * @param string              $suffix Owned table suffix.
 * @param int                 $id Exact fixture identity.
 * @param array<string,mixed> $fields Authority changes.
 * @return void
 * @throws RuntimeException When the controlled change fails.
 */
function mcp_editor_composition_update( $suffix, $id, array $fields ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Controlled authority-loss experiment on synthetic data.
	if ( 1 !== $wpdb->update( $wpdb->prefix . $suffix, $fields, array( 'id' => $id ) ) ) {
		throw new RuntimeException( 'Composition fixture authority could not be changed.' );
	}
}

/**
 * Require one successful tool result and its independently expected status.
 *
 * @param array<string,mixed> $response Actual HTTPS result.
 * @param int                 $status Expected application status.
 * @return bool Whether the exact operation succeeded.
 */
function mcp_editor_composition_ok( array $response, $status = 200 ) {
	$success = 200 === $response['status'] && $status === mcp_editor_oauth_tool_status( $response )
		&& empty( $response['json']['result']['isError'] );
	if ( ! $success ) {
		$structured = mcp_editor_oauth_structured( $response );
		$code       = $structured['data']['code'] ?? $response['json']['code'] ?? $response['json']['error']['code'] ?? '';
		printf( "BLOCKED mcp_editor.composition_probe http=%d,status=%d,error=%d,code=%s\n", (int) $response['status'], (int) mcp_editor_oauth_tool_status( $response ), (int) ! empty( $response['json']['result']['isError'] ), sanitize_key( (string) $code ) );
	}
	return $success;
}

/**
 * Require a policy denial rather than a transport, schema or server failure.
 *
 * @param array<string,mixed> $response Actual HTTPS result.
 * @return bool Whether current authority denied the request.
 */
function mcp_editor_composition_denied( array $response ) {
	return ! empty( $response['json']['result']['isError'] )
		&& in_array( mcp_editor_oauth_tool_status( $response ), array( 401, 403, 404 ), true );
}

/**
 * Exercise optional host delivery authority through the installed site.
 *
 * @param string $asset_path Existing same-origin signed asset path and query.
 * @param string $pdf Exact expected bytes for the original signed URL.
 * @param string $label Fixed fixture label: working or published.
 * @return void
 * @throws RuntimeException When an option inverse cannot be proved.
 */
function mcp_editor_composition_gateway_lifecycle_probe( string $asset_path, string $pdf, string $label ): void {
	global $wpdb;
	$native_db    = $wpdb;
	$native_actor = get_current_user_id();
	if ( ! in_array( $label, array( 'working', 'published' ), true ) ) {
		throw new RuntimeException( 'The gateway fixture label is invalid.' );
	}
	$assert             = static function ( $condition, $phase ) use ( $label ) {
		if ( ! $condition ) {
			printf( "FAIL mcp_editor.composition_gateway %s_%s=0\n", esc_html( $label ), esc_html( $phase ) );
			throw new RuntimeException( 'A gateway lifecycle assertion failed.' );
		}
		mcp_editor_oauth_assert( true, 'composition_gateway_' . $label . '_' . $phase );
	};
	$context_unchanged  = static function () use ( $native_db, $native_actor ) {
		return ( $GLOBALS['wpdb'] ?? null ) === $native_db && get_current_user_id() === $native_actor;
	};
	$clear_option_cache = static function ( $name ) {
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	};
	$assert( $native_db instanceof wpdb && 'wpdb' === get_class( $native_db ) && isset( $native_db->options ) && '' !== $native_db->options, 'native_wpdb' );
	$assert( false === Free_Library_Transaction_State::is_active( $native_db ), 'transaction_idle_before' );
	$read_options   = static function () use ( $native_db ) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Snapshot only the exact native options used by this bounded fixture.
		$rows = $native_db->get_results(
			$native_db->prepare(
				'SELECT option_id, option_name, option_value, autoload FROM %i WHERE option_name IN (%s,%s,%s,%s,%s) ORDER BY option_name',
				$native_db->options,
				'active_plugins',
				'iarf_lms_db_version',
				'iarf_lms_localization_migration_pending',
				'iarf_lms_state_migration_pending',
				'iarf_lms_learning_migration_pending'
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( '' !== $native_db->last_error || ! is_array( $rows ) || 5 !== count( $rows ) ) {
			throw new RuntimeException( 'The native gateway option rows are unavailable.' );
		}
		$by_name = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['option_name'] ) || isset( $by_name[ $row['option_name'] ] )
				|| ! array_key_exists( 'option_id', $row ) || ! array_key_exists( 'option_value', $row ) || ! array_key_exists( 'autoload', $row ) ) {
				throw new RuntimeException( 'The native gateway option rows are malformed.' );
			}
			$by_name[ $row['option_name'] ] = $row;
		}
		if ( ! isset( $by_name['active_plugins'], $by_name['iarf_lms_db_version'], $by_name['iarf_lms_localization_migration_pending'], $by_name['iarf_lms_state_migration_pending'], $by_name['iarf_lms_learning_migration_pending'] ) ) {
			throw new RuntimeException( 'The native gateway option rows are incomplete.' );
		}
		return $by_name;
	};
	$original       = $read_options();
	$marker_before  = $original['iarf_lms_state_migration_pending'];
	$plugins_before = $original['active_plugins'];
	$assert(
		'0' === $marker_before['option_value']
		&& '0' === $original['iarf_lms_localization_migration_pending']['option_value']
		&& '0' === $original['iarf_lms_learning_migration_pending']['option_value'],
		'network_migrations_current'
	);
	$plugins = maybe_unserialize( $plugins_before['option_value'] );
	$assert( is_array( $plugins ) && array_is_list( $plugins ) && array_filter( $plugins, 'is_string' ) === $plugins, 'active_plugins_serialized_list' );
	$remaining_plugins = array();
	$removed_count     = 0;
	foreach ( $plugins as $plugin ) {
		if ( 'iarf-network/iarf-network.php' === $plugin ) {
			++$removed_count;
		} else {
			$remaining_plugins[] = $plugin;
		}
	}
	$assert( 1 === $removed_count, 'network_plugin_active' );
	$plugin_fault                 = $plugins_before;
	$plugin_fault['option_value'] = maybe_serialize( $remaining_plugins );
	$assert( $plugin_fault['option_value'] !== $plugins_before['option_value'], 'plugin_fault_changes_value' );
	$positive = static function ( $phase ) use ( $asset_path, $pdf, $label, $assert, $context_unchanged ) {
		$get = mcp_editor_oauth_http( 'GET', $asset_path );
		$assert( 200 === $get['status'] && $pdf === $get['body'], $phase . '_get' );
		if ( 'working' === $label ) {
			$head = mcp_editor_oauth_http( 'HEAD', $asset_path );
			$assert( 200 === $head['status'] && '' === $head['body'], $phase . '_head' );
		}
		$assert( $context_unchanged(), $phase . '_context' );
	};
	$denied   = static function ( array $response, $method, $phase ) use ( $pdf, $assert ) {
		$body = is_string( $response['body'] ?? null ) ? $response['body'] : '';
		$assert( in_array( $response['status'] ?? 0, array( 401, 403, 404 ), true ), $phase . '_status' );
		$assert( false === strpos( $body, '%PDF-' ) && $pdf !== $body, $phase . '_no_pdf' );
		if ( 'HEAD' === $method ) {
			$assert( '' === $body, $phase . '_head_empty' );
		}
		$headers      = is_array( $response['headers'] ?? null ) ? $response['headers'] : array();
		$content_type = strtolower( trim( (string) ( $headers['content-type'] ?? '' ) ) );
		$content_type = trim( explode( ';', $content_type, 2 )[0] );
		$assert( 'application/pdf' !== $content_type, $phase . '_content_type' );
	};
	$positive( 'baseline' );
	if ( 'published' === $label ) {
		// The host currently classifies this reader-asset surface as GET only.
		// Its unsupported HEAD must not masquerade as an authority-fault proof.
		$before_head = mcp_editor_composition_media_probe();
		$head        = mcp_editor_oauth_http( 'HEAD', $asset_path );
		$after_head  = mcp_editor_composition_media_probe();
		$assert(
			403 === $head['status'] && '' === $head['body']
			&& is_numeric( $before_head['count'] ?? null ) && is_numeric( $after_head['count'] ?? null )
			&& (int) $before_head['count'] === (int) $after_head['count'] && $context_unchanged(),
			'reader_head_current_get_only_policy'
		);
	}
	$phases = array(
		// A version downgrade makes the host mark other migrations pending on boot.
		// This existing flag exercises the same unavailable authority with a finite inverse.
		'pending' => array( 'iarf_lms_state_migration_pending', $marker_before, array_replace( $marker_before, array( 'option_value' => '1' ) ) ),
		'plugins' => array( 'active_plugins', $plugins_before, $plugin_fault ),
	);
	foreach ( $phases as $phase => $change ) {
		$name                 = $change[0];
		$before               = $change[1];
		$fault                = $change[2];
		$fault_state          = $original;
		$fault_state[ $name ] = $fault;
		$write_attempted      = false;
		$fault_observed       = false;
		$assert( $read_options() === $original, $phase . '_preimage' );
		$assert( false === Free_Library_Transaction_State::is_active( $native_db ), $phase . '_transaction_idle' );
		try {
			$write_attempted = true;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Apply only the exact captured preimage for this bounded authority fault.
			$updated = $native_db->query(
				$native_db->prepare(
					'UPDATE %i SET option_value = %s WHERE option_id = %d AND option_name = %s AND option_value = %s AND autoload = %s',
					$native_db->options,
					$fault['option_value'],
					(int) $before['option_id'],
					$before['option_name'],
					$before['option_value'],
					$before['autoload']
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated_rows  = $native_db->rows_affected;
			$updated_error = $native_db->last_error;
			$clear_option_cache( $name );
			$after_apply    = $read_options();
			$fault_observed = $fault_state === $after_apply;
			$assert( 1 === $updated && 1 === $updated_rows && '' === $updated_error, $phase . '_native_write_ack' );
			$assert( $fault_observed, $phase . '_fault_readback' );
			$before_probe = mcp_editor_composition_media_probe();
			$count_before = $before_probe['count'] ?? null;
			$assert( is_numeric( $count_before ), $phase . '_probe_preimage' );
			$get = mcp_editor_oauth_http( 'GET', $asset_path );
			$denied( $get, 'GET', $phase . '_get_denied' );
			if ( 'working' === $label ) {
				$head = mcp_editor_oauth_http( 'HEAD', $asset_path );
				$denied( $head, 'HEAD', $phase . '_head_denied' );
			}
			$after_probe = mcp_editor_composition_media_probe();
			// Working authorization precedes dispatch; published reader authorization
			// lives inside its callback, before resolving or opening protected bytes.
			$expected_dispatches = 'working' === $label ? 0 : 1;
			$assert( is_numeric( $after_probe['count'] ?? null ) && (int) $count_before + $expected_dispatches === (int) $after_probe['count'], $phase . '_expected_media_dispatch' );
			if ( 'published' === $label ) {
				$assert( 0 === (int) ( $after_probe['actor'] ?? -1 ) && 'after_permissions' === ( $after_probe['phase'] ?? '' ), $phase . '_dispatch_stays_anonymous' );
			}
			$assert( $context_unchanged(), $phase . '_request_context' );
			$assert( $read_options() === $fault_state, $phase . '_fault_persisted' );
		} finally {
			if ( $write_attempted ) {
				try {
					$current = $read_options();
					if ( $fault_state === $current ) {
						// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore only the exact fault preimage captured above.
						$restored = $native_db->query(
							$native_db->prepare(
								'UPDATE %i SET option_value = %s WHERE option_id = %d AND option_name = %s AND option_value = %s AND autoload = %s',
								$native_db->options,
								$before['option_value'],
								(int) $fault['option_id'],
								$fault['option_name'],
								$fault['option_value'],
								$fault['autoload']
							)
						);
						// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						if ( 1 !== $restored || 1 !== (int) $native_db->rows_affected || '' !== $native_db->last_error ) {
							throw new RuntimeException( 'The gateway option inverse was not acknowledged.' );
						}
						$fault_observed = true;
					}
					$clear_option_cache( $name );
					$current = $read_options();
					if ( $current !== $original || ! $context_unchanged() ) {
						throw new RuntimeException( 'The gateway option inverse readback did not match.' );
					}
					if ( false !== Free_Library_Transaction_State::is_active( $native_db ) ) {
						throw new RuntimeException( 'The gateway fixture did not return to an idle transaction state.' );
					}
				} catch ( Throwable $restore_error ) {
					unset( $restore_error );
					throw new RuntimeException( 'The composition gateway option inverse could not be proved.' );
				}
				$assert( true, $phase . '_inverse_exact' );
				if ( $fault_observed ) {
					$positive( $phase . '_restored' );
				}
			}
		}
	}
	$assert( $read_options() === $original, 'options_original_at_end' );
	$assert( $context_unchanged(), 'native_context_at_end' );
	$assert( false === Free_Library_Transaction_State::is_active( $native_db ), 'transaction_idle_at_end' );
}

/**
 * Obtain a working version using a fixed explicit course context.
 *
 * @param string $token Actual OAuth access token.
 * @param int    $version_id Canonical version.
 * @param int    $course_id Native course.
 * @return array<string,mixed> Actual HTTPS result.
 */
function mcp_editor_composition_working( $token, $version_id, $course_id ) {
	return mcp_editor_oauth_tool(
		$token,
		'library_get',
		array(
			'resource' => 'reader_version',
			'id'       => $version_id,
			'params'   => array(
				'lms_course_id' => $course_id,
				'view'          => 'working_draft',
			),
		)
	);
}

/**
 * Publish synthetic working state through the host's actual bounded job saga.
 *
 * @param int $course_id Exact synthetic course.
 * @param int $actor_id Native publication administrator.
 * @param int $stage_id Owned working Library copy.
 * @return int Ready one-hop published delivery version.
 * @throws RuntimeException When native publication cannot complete.
 */
function mcp_editor_composition_publish( $course_id, $actor_id, $stage_id ) {
	global $wpdb;
	$prior_actor = get_current_user_id();
	try {
		wp_set_current_user( $actor_id );
		$course  = mcp_editor_composition_row( 'iarf_lms_courses', $course_id );
		$service = new IARF_LMS_Publication_Service();
		$result  = $service->request_publication(
			$course_id,
			(int) $course['content_revision'],
			$actor_id,
			'defer',
			array(
				'announcements' => 'suppress',
				'reminders'     => 'suppress',
			)
		);
		if ( is_wp_error( $result ) ) {
			printf( "BLOCKED mcp_editor.composition_publication code=%s\n", sanitize_key( $result->get_error_code() ) );
			throw new RuntimeException( 'The native publication request was refused.' );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh bounded inspection of this fixture's native publication saga only.
		$revision_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE course_id = %d AND content_revision = %d ORDER BY id DESC LIMIT 1', $wpdb->prefix . 'iarf_lms_course_revisions', $course_id, (int) $course['content_revision'] ) );
		if ( $revision_id < 1 || '' !== $wpdb->last_error ) {
			throw new RuntimeException( 'The native publication revision is missing.' );
		}
		for ( $round = 0; $round < 10; ++$round ) {
			$revision = mcp_editor_composition_row( 'iarf_lms_course_revisions', $revision_id );
			if ( 'published' === $revision['revision_state'] ) {
				break;
			}
			$jobs = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE course_id = %d AND revision_id = %d AND job_status IN (%s,%s) AND (next_attempt_at IS NULL OR next_attempt_at <= UTC_TIMESTAMP()) ORDER BY job_order,id LIMIT 10', $wpdb->prefix . 'iarf_lms_sync_jobs', $course_id, $revision_id, 'queued', 'failed' ) );
			if ( '' !== $wpdb->last_error || ! is_array( $jobs ) || array() === $jobs ) {
				break;
			}
			foreach ( $jobs as $job_id ) {
				$service->process_job( (int) $job_id );
			}
		}
		$revision = mcp_editor_composition_row( 'iarf_lms_course_revisions', $revision_id );
		$course   = mcp_editor_composition_row( 'iarf_lms_courses', $course_id );
		if ( 'published' !== $revision['revision_state'] || 'published' !== $course['status'] || $revision_id !== (int) $course['published_revision_id'] ) {
			$diagnostics = $wpdb->get_results( $wpdb->prepare( 'SELECT job_type,job_status,last_error FROM %i WHERE course_id = %d AND revision_id = %d ORDER BY job_order,id LIMIT 20', $wpdb->prefix . 'iarf_lms_sync_jobs', $course_id, $revision_id ), ARRAY_A );
			foreach ( is_array( $diagnostics ) ? $diagnostics : array() as $diagnostic ) {
				$code = preg_match( '/\A\[([a-z0-9_-]{1,100})\]/i', (string) $diagnostic['last_error'], $match ) ? sanitize_key( $match[1] ) : '';
				printf( "BLOCKED mcp_editor.composition_job type=%s,status=%s,code=%s\n", sanitize_key( $diagnostic['job_type'] ), sanitize_key( $diagnostic['job_status'] ), sanitize_key( $code ) );
			}
			throw new RuntimeException( 'The native publication jobs did not complete.' );
		}
		$delivery_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE source_version_id = %d AND item_id > 0 AND readiness_status = %s', $wpdb->prefix . 'free_library_item_versions', $stage_id, 'ready' ) );
		if ( '' !== $wpdb->last_error || ! is_array( $delivery_ids ) || 1 !== count( $delivery_ids ) || (int) $delivery_ids[0] === $stage_id ) {
			throw new RuntimeException( 'The native one-hop published delivery is missing.' );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $delivery_ids[0];
	} finally {
		wp_set_current_user( $prior_actor );
	}
}

if ( defined( 'MCP_EDITOR_COMPOSITION_HELPERS_ONLY' ) && true === MCP_EDITOR_COMPOSITION_HELPERS_ONLY ) {
	return;
}

try {
	if ( '1' !== getenv( 'MCP_EDITOR_COMPOSITION' ) || ! defined( 'BP_VERSION' ) || '14.5.2' !== BP_VERSION
		|| ! class_exists( 'IARF_LMS_Library_Authoring_Gateway' ) || ! function_exists( 'groups_create_group' ) ) {
		throw new RuntimeException( 'The actual pinned composition is unavailable.' );
	}
	mcp_editor_oauth_assert( bp_is_active( 'groups' ), 'composition_real_groups_component_active' );
	$approval = new ReflectionFunction( 'iarf_user_is_approved' );
	mcp_editor_oauth_assert(
		str_ends_with( (string) $approval->getFileName(), '/iarf-network/inc/security-core.php' )
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Proves the isolated runtime mounts are immutable.
		&& ! is_writable( WP_PLUGIN_DIR . '/iarf-network' ) && ! is_writable( WP_PLUGIN_DIR . '/buddypress' ),
		'composition_real_network_approval_and_immutable_plugins'
	);
	$readiness = IARF_LMS_Library_Authoring_Gateway::readiness();
	mcp_editor_oauth_assert( ! empty( $readiness['ready'] ), 'composition_native_lms_schema_ready' );
	$runtime  = ConnectPlugin::instance()->runtime();
	$resource = $runtime->registry->byId( 'free-library' );
	$scopes   = array( 'library.content.write', 'library.import', 'library.personal.write', 'library.read', 'library.sharing' );
	$admin    = get_user_by( 'login', 'fixture-admin' );
	$editor   = get_user_by( 'login', 'fixture-editor' );
	if ( ! $admin instanceof WP_User || ! $editor instanceof WP_User ) {
		throw new RuntimeException( 'The original fixture principals are missing.' );
	}
	$actors = array(
		'admin'  => (int) $admin->ID,
		'editor' => (int) $editor->ID,
	);
	foreach ( array( 'group_admin', 'moderator', 'member', 'outsider', 'manager', 'translator', 'learner' ) as $fixture_role ) {
		$actor = wp_insert_user(
			array(
				'user_login' => 'composition-' . $fixture_role,
				'user_pass'  => wp_generate_password( 40, true, true ),
				'role'       => 'subscriber',
			)
		);
		if ( is_wp_error( $actor ) || $actor < 1 ) {
			throw new RuntimeException( 'The composition principal could not be created.' );
		}
		$actors[ $fixture_role ] = (int) $actor;
	}
	$client = new PublicClientV1( 'library-composition-fixture', 'Disposable Library composition', array( 'https://client.example.invalid/composition' ) );
	$runtime->provider->registerClient( $client, $actors['admin'] );
	$tokens = array();
	foreach ( $actors as $fixture_role => $actor ) {
		update_user_meta( $actor, 'iarf_approval_status', 'approved' );
		delete_user_meta( $actor, 'fixture_oauth_blocked' );
		$tokens[ $fixture_role ] = mcp_editor_oauth_issue( $runtime, $resource, $client, $actor, $scopes );
	}
	mcp_editor_oauth_assert( ! user_can( $actors['group_admin'], 'edit_others_posts' ) && ! user_can( $actors['manager'], 'manage_options' ), 'composition_non_editor_relationship_principals' );
	foreach ( array( 'editor', 'member' ) as $fixture_role ) {
		$capabilities = mcp_editor_oauth_tool( $tokens[ $fixture_role ]['access_token'], 'library_get', array( 'resource' => 'capabilities' ) );
		mcp_editor_oauth_assert( mcp_editor_composition_ok( $capabilities ), 'composition_outer_transport_eligible_' . $fixture_role );
	}
	$invalid = mcp_editor_oauth_mcp_with_headers( 'initialize', array(), array( 'Authorization: Bearer malformed-composition-credential' ) );
	mcp_editor_oauth_assert( 401 === $invalid['status'], 'composition_invalid_bearer_remains_denied' );
	foreach ( array( 'GET', 'DELETE' ) as $http_method ) {
		$unsupported = mcp_editor_oauth_http( $http_method, '/wp-json/free-library/v1/mcp', null, array( 'Authorization: Bearer ' . $tokens['member']['access_token'] ) );
		mcp_editor_oauth_assert( 405 === $unsupported['status'], 'composition_unsupported_transport_' . strtolower( $http_method ) );
	}
	require_once ABSPATH . WPINC . '/class-wp-application-passwords.php';
	foreach ( array(
		'editor' => 200,
		'member' => 403,
	) as $fixture_role => $native_status ) {
		$native_user     = get_userdata( $actors[ $fixture_role ] );
		$native_password = WP_Application_Passwords::create_new_application_password( $actors[ $fixture_role ], array( 'name' => 'composition-native-control' ) );
		if ( ! $native_user instanceof WP_User || ! is_array( $native_password ) || ! is_string( $native_password[0] ?? null ) ) {
			throw new RuntimeException( 'The native composition control could not be created.' );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The actual native Application Password control requires the Basic wire format.
		$native_headers = array( 'Authorization: Basic ' . base64_encode( $native_user->user_login . ':' . str_replace( ' ', '', $native_password[0] ) ) );
		$native_result  = mcp_editor_oauth_mcp_with_headers( 'initialize', array(), $native_headers );
		mcp_editor_oauth_assert( $native_status === $native_result['status'], 'composition_native_admission_' . $fixture_role );
		WP_Application_Passwords::delete_application_password( $actors[ $fixture_role ], $native_password[1]['uuid'] );
	}

	$group_a = groups_create_group(
		array(
			'creator_id' => $actors['admin'],
			'name'       => 'Synthetic OAuth group A',
			'slug'       => 'oauth-composition-a',
			'status'     => 'private',
		)
	);
	$group_b = groups_create_group(
		array(
			'creator_id' => $actors['admin'],
			'name'       => 'Synthetic OAuth group B',
			'slug'       => 'oauth-composition-b',
			'status'     => 'private',
		)
	);
	if ( ! is_int( $group_a ) || $group_a < 1 || ! is_int( $group_b ) || $group_b < 1 ) {
		throw new RuntimeException( 'Real BuddyPress groups could not be created.' );
	}
	foreach ( array( 'group_admin', 'moderator', 'member' ) as $fixture_role ) {
		if ( ! groups_join_group( $group_a, $actors[ $fixture_role ] ) ) {
			throw new RuntimeException( 'Real BuddyPress membership could not be created.' );
		}
	}
	mcp_editor_oauth_assert(
		groups_promote_member( $actors['group_admin'], $group_a, 'admin', $actors['admin'] ) && groups_promote_member( $actors['moderator'], $group_a, 'mod', $actors['admin'] )
		&& groups_is_user_admin( $actors['group_admin'], $group_a ) && groups_is_user_mod( $actors['moderator'], $group_a ),
		'composition_real_group_admin_and_moderator'
	);
	$collection = mcp_editor_oauth_seed_collection( $actors['admin'], hash( 'sha256', 'composition-collection' ) );
	mcp_editor_composition_update( 'free_library_collections', $collection, array( 'bp_group_id' => $group_a ) );
	foreach ( array( 'group_admin', 'moderator', 'member' ) as $fixture_role ) {
		$read = mcp_editor_oauth_tool(
			$tokens[ $fixture_role ]['access_token'],
			'library_get',
			array(
				'resource' => 'collection',
				'id'       => $collection,
			)
		);
		mcp_editor_oauth_assert( mcp_editor_composition_ok( $read ), 'composition_group_collection_read_' . $fixture_role );
	}
	$foreign = mcp_editor_oauth_tool(
		$tokens['outsider']['access_token'],
		'library_get',
		array(
			'resource' => 'collection',
			'id'       => $collection,
		)
	);
	mcp_editor_oauth_assert( mcp_editor_composition_denied( $foreign ), 'composition_group_collection_foreign_denied' );
	foreach ( array( 'group_admin', 'moderator' ) as $fixture_role ) {
		$fixture_title = 'Synthetic ' . $fixture_role . ' curation';
		$write         = mcp_editor_oauth_tool(
			$tokens[ $fixture_role ]['access_token'],
			'library_update',
			array(
				'resource' => 'collection',
				'id'       => $collection,
				'data'     => array( 'title' => $fixture_title ),
			)
		);
		mcp_editor_oauth_assert( mcp_editor_composition_ok( $write ) && $fixture_title === mcp_editor_composition_row( 'free_library_collections', $collection )['title'], 'composition_group_curation_' . $fixture_role );
	}
	$before = mcp_editor_composition_row( 'free_library_collections', $collection );
	foreach ( array( 'member', 'outsider' ) as $fixture_role ) {
		$write = mcp_editor_oauth_tool(
			$tokens[ $fixture_role ]['access_token'],
			'library_update',
			array(
				'resource' => 'collection',
				'id'       => $collection,
				'data'     => array( 'title' => 'Forbidden synthetic write' ),
			)
		);
		mcp_editor_oauth_assert( mcp_editor_composition_denied( $write ) && $before === mcp_editor_composition_row( 'free_library_collections', $collection ), 'composition_group_curation_denied_' . $fixture_role );
	}
	$move = mcp_editor_oauth_tool(
		$tokens['group_admin']['access_token'],
		'library_update',
		array(
			'resource' => 'collection',
			'id'       => $collection,
			'data'     => array( 'bp_group_id' => $group_b ),
		)
	);
	mcp_editor_oauth_assert( mcp_editor_composition_denied( $move ) && $before === mcp_editor_composition_row( 'free_library_collections', $collection ), 'composition_group_admin_cannot_move_to_foreign_group' );
	$created = mcp_editor_oauth_tool(
		$tokens['group_admin']['access_token'],
		'library_create',
		array(
			'resource' => 'collection',
			'data'     => array(
				'title'       => 'Synthetic group curation',
				'bp_group_id' => $group_a,
				'visibility'  => 'private',
			),
		)
	);
	mcp_editor_oauth_assert( mcp_editor_composition_ok( $created, 201 ), 'composition_group_admin_can_create_collection' );
	$foreign_create = mcp_editor_oauth_tool(
		$tokens['group_admin']['access_token'],
		'library_create',
		array(
			'resource' => 'collection',
			'data'     => array(
				'title'       => 'Forbidden group collection',
				'bp_group_id' => $group_b,
				'visibility'  => 'private',
			),
		)
	);
	mcp_editor_oauth_assert( mcp_editor_composition_denied( $foreign_create ), 'composition_group_admin_foreign_create_denied' );
	$authored_collection = mcp_editor_oauth_seed_collection( $actors['group_admin'], hash( 'sha256', 'composition-group-authored-collection' ) );
	mcp_editor_composition_update( 'free_library_collections', $authored_collection, array( 'bp_group_id' => $group_a ) );
	$authored_before = mcp_editor_composition_row( 'free_library_collections', $authored_collection );

	$item  = mcp_editor_oauth_seed_item( $tokens['admin']['access_token'], 'Synthetic private group PDF', $actors['admin'], 'publish', 'private' );
	$media = mcp_editor_oauth_seed_protected_media( $item, $actors['admin'] );
	mcp_editor_composition_insert(
		'free_library_collection_relationships',
		array(
			'collection_id' => $collection,
			'item_id'       => $item,
		)
	);
	$member_reader = mcp_editor_oauth_tool(
		$tokens['member']['access_token'],
		'library_get',
		array(
			'resource' => 'reader_version',
			'id'       => $media['version_id'],
		)
	);
	$member_url    = mcp_editor_oauth_find_url( mcp_editor_oauth_structured( $member_reader ), 'asset_url' );
	$member_path   = mcp_editor_oauth_local_url_path( $member_url );
	$member_claims = mcp_editor_oauth_media_claims( $member_url );
	mcp_editor_oauth_assert( mcp_editor_composition_ok( $member_reader ) && is_string( $member_path ) && 3 === ( $member_claims['v'] ?? 0 ) && $actors['member'] === ( $member_claims['u'] ?? 0 ), 'composition_group_member_signed_reader' );
	$bytes = mcp_editor_oauth_http( 'GET', $member_path );
	mcp_editor_oauth_assert( 200 === $bytes['status'] && $media['pdf'] === $bytes['body'], 'composition_group_member_cookieless_bytes' );
	$outsider_reader = mcp_editor_oauth_tool(
		$tokens['outsider']['access_token'],
		'library_get',
		array(
			'resource' => 'reader_version',
			'id'       => $media['version_id'],
		)
	);
	mcp_editor_oauth_assert( mcp_editor_composition_denied( $outsider_reader ), 'composition_private_group_reader_outsider_denied' );
	mcp_editor_oauth_assert( groups_remove_member( $actors['member'], $group_a, $actors['admin'] ), 'composition_real_group_membership_removed' );
	$old_bytes   = mcp_editor_oauth_http( 'GET', $member_path );
	$lost_reader = mcp_editor_oauth_tool(
		$tokens['member']['access_token'],
		'library_get',
		array(
			'resource' => 'reader_version',
			'id'       => $media['version_id'],
		)
	);
	mcp_editor_oauth_assert( in_array( $old_bytes['status'], array( 401, 403, 404 ), true ) && mcp_editor_composition_denied( $lost_reader ), 'composition_membership_loss_revokes_reader_and_old_bytes' );
	$runtime->provider->verifyAccessToken( $tokens['member']['access_token'], $resource );
	mcp_editor_oauth_assert( true, 'composition_membership_loss_keeps_oauth_grant_active' );
	mcp_editor_oauth_assert( groups_demote_member( $actors['group_admin'], $group_a, $actors['admin'] ), 'composition_real_group_admin_demoted' );
	$demoted = mcp_editor_oauth_tool(
		$tokens['group_admin']['access_token'],
		'library_update',
		array(
			'resource' => 'collection',
			'id'       => $collection,
			'data'     => array( 'title' => 'Demoted write' ),
		)
	);
	mcp_editor_oauth_assert( mcp_editor_composition_denied( $demoted ) && $before === mcp_editor_composition_row( 'free_library_collections', $collection ), 'composition_group_admin_loss_denies_old_token_write' );
	$demoted_author = mcp_editor_oauth_tool(
		$tokens['group_admin']['access_token'],
		'library_update',
		array(
			'resource' => 'collection',
			'id'       => $authored_collection,
			'data'     => array( 'title' => 'Demoted author write' ),
		)
	);
	mcp_editor_oauth_assert( mcp_editor_composition_denied( $demoted_author ) && $authored_before === mcp_editor_composition_row( 'free_library_collections', $authored_collection ), 'composition_group_admin_loss_denies_authored_collection_write' );
	$demoted_detach = mcp_editor_oauth_tool(
		$tokens['group_admin']['access_token'],
		'library_update',
		array(
			'resource' => 'collection',
			'id'       => $authored_collection,
			'data'     => array( 'bp_group_id' => 0 ),
		)
	);
	mcp_editor_oauth_assert( mcp_editor_composition_denied( $demoted_detach ) && $authored_before === mcp_editor_composition_row( 'free_library_collections', $authored_collection ), 'composition_group_admin_loss_prevents_authored_collection_detach' );
	$demoted_author_read = mcp_editor_oauth_tool(
		$tokens['group_admin']['access_token'],
		'library_get',
		array(
			'resource' => 'collection',
			'id'       => $authored_collection,
		)
	);
	mcp_editor_oauth_assert( mcp_editor_composition_ok( $demoted_author_read ), 'composition_group_admin_loss_keeps_group_collection_read' );

	$course     = mcp_editor_composition_insert(
		'iarf_lms_courses',
		array(
			'title'               => 'Synthetic OAuth working course',
			'slug'                => 'oauth-composition-course',
			'type'                => 'self-paced',
			'status'              => 'draft',
			'manager_user_id'     => $actors['manager'],
			'instructor_id'       => 0,
			'access_mode'         => 'enrollment',
			'requires_enrollment' => 1,
			'source_language'     => 'en',
		)
	);
	$attachment = mcp_editor_composition_insert(
		'iarf_lms_attachments',
		array(
			'course_id'         => $course,
			'library_item_id'   => 0,
			'library_sync_mode' => 'owned',
		)
	);
	$original   = mcp_editor_composition_row( 'free_library_item_versions', $media['version_id'] );
	$copy       = $original;
	unset( $copy['id'] );
	$copy['item_id']           = 0;
	$copy['source_version_id'] = $media['version_id'];
	$copy['source_metadata']   = wp_json_encode(
		array(
			'lms_resource_copy_claim' => array(
				'contract_version'   => 1,
				'course_id'          => $course,
				'resource_id'        => $attachment,
				'source_item_id'     => $item,
				'source_version_id'  => $media['version_id'],
				'actor_id'           => $actors['admin'],
				'source_fingerprint' => ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $original ),
			),
		)
	);
	$copy_id                   = mcp_editor_composition_insert( 'free_library_item_versions', $copy );
	$track                     = mcp_editor_composition_insert(
		'iarf_lms_media_tracks',
		array(
			'course_id'        => $course,
			'entity_type'      => 'attachment',
			'entity_id'        => $attachment,
			'role'             => 'main',
			'language_code'    => 'en',
			'timeline_group'   => 'original',
			'readiness_status' => 'ready',
			'is_default'       => 1,
			'source_hash'      => hash( 'sha256', $media['pdf'] ),
		)
	);
	$source                    = mcp_editor_composition_insert(
		'iarf_lms_media_sources',
		array(
			'track_id'           => $track,
			'provider'           => 'library',
			'library_version_id' => $copy_id,
			'readiness_status'   => 'ready',
			'is_default'         => 1,
			'source_hash'        => hash( 'sha256', $media['pdf'] ),
		)
	);
	mcp_editor_composition_update( 'iarf_lms_attachments', $attachment, array( 'file_version_id' => $copy_id ) );
	$assignment  = mcp_editor_composition_insert(
		'iarf_lms_course_languages',
		array(
			'course_id'          => $course,
			'language_code'      => 'pl',
			'translator_user_id' => $actors['translator'],
		)
	);
	$copy_record = (object) mcp_editor_composition_row( 'free_library_item_versions', $copy_id );
	mcp_editor_oauth_assert( is_array( Free_Library_Course_Resource_Copy_Service::working_claim( $copy_record, $course ) ), 'composition_real_resource_copy_claim_valid' );
	$working_paths = array();
	foreach ( array( 'manager', 'translator' ) as $fixture_role ) {
		$working    = mcp_editor_composition_working( $tokens[ $fixture_role ]['access_token'], $copy_id, $course );
		$url        = mcp_editor_oauth_find_url( mcp_editor_oauth_structured( $working ), 'asset_url' );
		$asset_path = mcp_editor_oauth_local_url_path( $url );
		$claims     = mcp_editor_oauth_media_claims( $url );
		$query      = array();
		parse_str( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ), $query );
		mcp_editor_oauth_assert( mcp_editor_composition_ok( $working ) && is_string( $asset_path ) && 4 === ( $claims['v'] ?? 0 ) && $actors[ $fixture_role ] === ( $claims['u'] ?? 0 ) && $course === ( $claims['c'] ?? 0 ) && $copy_id === ( $claims['n'] ?? 0 ) && 'working' === ( $claims['m'] ?? '' ) && ! isset( $query['_wpnonce'] ) && ! isset( $query['view'] ), 'composition_working_reader_' . $fixture_role );
		$prior_probe = mcp_editor_composition_media_probe();
		$bytes       = mcp_editor_oauth_http( 'GET', $asset_path );
		$probe       = mcp_editor_composition_media_probe();
		mcp_editor_oauth_assert( 200 === $bytes['status'] && $media['pdf'] === $bytes['body'] && 0 === (int) ( $probe['actor'] ?? -1 ) && 'after_permissions' === ( $probe['phase'] ?? '' ) && (int) ( $probe['count'] ?? 0 ) === (int) ( $prior_probe['count'] ?? 0 ) + 1, 'composition_working_cookieless_bytes_' . $fixture_role );
		$working_paths[ $fixture_role ] = $asset_path;
	}
	mcp_editor_composition_gateway_lifecycle_probe( $working_paths['manager'], $media['pdf'], 'working' );
	foreach ( array( 'learner', 'outsider', 'group_admin', 'editor' ) as $fixture_role ) {
		$working = mcp_editor_composition_working( $tokens[ $fixture_role ]['access_token'], $copy_id, $course );
		mcp_editor_oauth_assert( mcp_editor_composition_denied( $working ), 'composition_working_unassigned_denied_' . $fixture_role );
	}
	foreach ( array( array( 'iarf_lms_media_sources', $source, 'readiness_status', 'draft', 'ready' ), array( 'iarf_lms_media_tracks', $track, 'readiness_status', 'draft', 'ready' ), array( 'free_library_item_versions', $copy_id, 'readiness_status', 'pending', 'ready' ), array( 'iarf_lms_media_tracks', $track, 'entity_id', $attachment + 999, $attachment ), array( 'iarf_lms_attachments', $attachment, 'library_sync_mode', 'linked', 'owned' ) ) as $index => $fault ) {
		mcp_editor_composition_update( $fault[0], $fault[1], array( $fault[2] => $fault[3] ) );
		$bytes = mcp_editor_oauth_http( 'GET', $working_paths['manager'] );
		mcp_editor_oauth_assert( in_array( $bytes['status'], array( 401, 403, 404 ), true ), 'composition_old_working_bytes_exact_native_authority_' . $index );
		mcp_editor_composition_update( $fault[0], $fault[1], array( $fault[2] => $fault[4] ) );
	}
	mcp_editor_composition_update( 'iarf_lms_courses', $course, array( 'manager_user_id' => $actors['outsider'] ) );
	$manager_bytes = mcp_editor_oauth_http( 'GET', $working_paths['manager'] );
	mcp_editor_oauth_assert( in_array( $manager_bytes['status'], array( 401, 403, 404 ), true ), 'composition_manager_loss_revokes_old_working_bytes' );
	mcp_editor_composition_update( 'iarf_lms_course_languages', $assignment, array( 'translator_user_id' => 0 ) );
	$translator_bytes = mcp_editor_oauth_http( 'GET', $working_paths['translator'] );
	mcp_editor_oauth_assert( in_array( $translator_bytes['status'], array( 401, 403, 404 ), true ), 'composition_translator_loss_revokes_old_working_bytes' );
	mcp_editor_composition_update( 'iarf_lms_course_languages', $assignment, array( 'translator_user_id' => $actors['translator'] ) );
	update_user_meta( $actors['translator'], 'iarf_approval_status', 'pending' );
	mcp_editor_oauth_assert( in_array( mcp_editor_oauth_http( 'GET', $working_paths['translator'] )['status'], array( 401, 403, 404 ), true ), 'composition_native_account_approval_loss_revokes_bytes' );
	update_user_meta( $actors['translator'], 'iarf_approval_status', 'approved' );
	mcp_editor_oauth_assert( 200 === mcp_editor_oauth_http( 'GET', $working_paths['translator'] )['status'], 'composition_restored_native_authority_permits_active_grant' );
	$runtime->provider->revokeGrant( $tokens['translator']['grant_id'], $actors['translator'] );
	mcp_editor_oauth_assert( in_array( mcp_editor_oauth_http( 'GET', $working_paths['translator'] )['status'], array( 401, 403, 404 ), true ), 'composition_oauth_grant_loss_revokes_working_bytes' );

	$delivery_id = mcp_editor_composition_publish( $course, $actors['admin'], $copy_id );
	$membership  = new IARF_LMS_Enrollment_Service();
	$prior_user  = get_current_user_id();
	try {
		wp_set_current_user( $actors['learner'] );
		$enrolled = $membership->enroll_user( $course, $actors['learner'] );
	} finally {
		wp_set_current_user( $prior_user );
	}
	mcp_editor_oauth_assert( is_array( $enrolled ) && true === ( $enrolled['success'] ?? false ) && 'active' === ( $enrolled['status'] ?? '' ), 'composition_real_published_enrollment_admitted' );
	mcp_editor_oauth_assert( mcp_editor_composition_denied( mcp_editor_composition_working( $tokens['learner']['access_token'], $copy_id, $course ) ), 'composition_enrolled_learner_cannot_read_working_copy' );
	$published = IARF_LMS_Library_Gateway::authorize_published_media_read( $course, $delivery_id, $actors['learner'] );
	mcp_editor_oauth_assert( 'allow' === ( $published['decision'] ?? '' ) && $delivery_id !== $copy_id, 'composition_real_native_published_learner_authority' );
	$published_reader = mcp_editor_oauth_tool(
		$tokens['learner']['access_token'],
		'library_get',
		array(
			'resource' => 'reader_version',
			'id'       => $delivery_id,
		)
	);
	$published_url    = mcp_editor_oauth_find_url( mcp_editor_oauth_structured( $published_reader ), 'asset_url' );
	$published_path   = mcp_editor_oauth_local_url_path( $published_url );
	$published_claims = mcp_editor_oauth_media_claims( $published_url );
	parse_str( (string) wp_parse_url( $published_url, PHP_URL_QUERY ), $published_query );
	mcp_editor_oauth_assert( mcp_editor_composition_ok( $published_reader ) && is_string( $published_path ) && 3 === ( $published_claims['v'] ?? 0 ) && $actors['learner'] === ( $published_claims['u'] ?? 0 ) && ! isset( $published_query['_wpnonce'] ), 'composition_published_learner_signed_reader' );
	$before_published_bytes = mcp_editor_composition_media_probe();
	$published_bytes        = mcp_editor_oauth_http( 'GET', $published_path );
	if ( 200 !== $published_bytes['status'] ) {
		printf( "BLOCKED mcp_editor.composition_published_bytes http=%d,code=%s\n", (int) $published_bytes['status'], sanitize_key( (string) ( $published_bytes['json']['code'] ?? '' ) ) );
	}
	mcp_editor_oauth_assert( 200 === $published_bytes['status'] && $media['pdf'] === $published_bytes['body'], 'composition_published_learner_cookieless_bytes' );
	$after_published_bytes = mcp_editor_composition_media_probe();
	mcp_editor_oauth_assert( (int) ( $before_published_bytes['count'] ?? 0 ) + 1 === (int) ( $after_published_bytes['count'] ?? 0 ) && 0 === ( $after_published_bytes['actor'] ?? -1 ) && 'after_permissions' === ( $after_published_bytes['phase'] ?? '' ), 'composition_published_bytes_preserve_anonymous_actor_after_permissions' );
	mcp_editor_composition_gateway_lifecycle_probe( $published_path, $media['pdf'], 'published' );
	$source_reader = mcp_editor_oauth_tool(
		$tokens['learner']['access_token'],
		'library_get',
		array(
			'resource' => 'reader_version',
			'id'       => $media['version_id'],
		)
	);
	$foreign_read  = mcp_editor_oauth_tool(
		$tokens['member']['access_token'],
		'library_get',
		array(
			'resource' => 'reader_version',
			'id'       => $delivery_id,
		)
	);
	mcp_editor_oauth_assert( mcp_editor_composition_denied( $source_reader ) && mcp_editor_composition_denied( $foreign_read ), 'composition_published_delivery_grants_no_source_or_foreign_access' );
	$prior_user = get_current_user_id();
	try {
		wp_set_current_user( $actors['admin'] );
		$removed = $membership->update_enrollment_status( $course, $actors['learner'], 'dropped' );
	} finally {
		wp_set_current_user( $prior_user );
	}
	mcp_editor_oauth_assert( true === $removed, 'composition_real_published_enrollment_removed' );
	$lost_published = mcp_editor_oauth_tool(
		$tokens['learner']['access_token'],
		'library_get',
		array(
			'resource' => 'reader_version',
			'id'       => $delivery_id,
		)
	);
	mcp_editor_oauth_assert( mcp_editor_composition_denied( $lost_published ) && in_array( mcp_editor_oauth_http( 'GET', $published_path )['status'], array( 401, 403, 404 ), true ), 'composition_published_enrollment_loss_revokes_descriptor_and_old_bytes' );
	$runtime->provider->verifyAccessToken( $tokens['learner']['access_token'], $resource );
	mcp_editor_oauth_assert( true, 'composition_published_enrollment_loss_keeps_oauth_grant_active' );
	require __DIR__ . '/composition-read-profile.php';
	mcp_editor_composition_private_page_profile( $actors );
	printf( "PASS mcp_editor.composition assertions=%d\n", (int) $GLOBALS['mcp_editor_oauth_assertions'] );
} catch ( Throwable $error ) {
	// Fixed diagnostics do not serialize synthetic credentials or response bodies.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Isolated CLI result with bounded class/file/line values only.
	fwrite( STDERR, sprintf( "BLOCKED mcp_editor.composition type=%s,file=%s,line=%d\n", sanitize_key( get_class( $error ) ), sanitize_key( basename( $error->getFile() ) ), $error->getLine() ) );
	exit( 2 );
}
