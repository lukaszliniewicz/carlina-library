<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone regression fixture with a bounded SQL double.
/**
 * Biography errors propagate through actual item formatting and read entrypoints.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

$GLOBALS['item_read_policy_fixture_only'] = true;
require_once __DIR__ . '/item-read-policy-boundary-regression.php';
require_once __DIR__ . '/fixtures/buddypress-profile-visibility.php';
unset( $GLOBALS['item_read_policy_fixture_only'] );

/**
 * Unit-only parser substitute for the accepted avatar control.
 *
 * @param string $url Returned absolute avatar URL.
 * @return array|false Parsed components.
 */
function wp_parse_url( $url ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Unit shim; parent owns native parser qualification.
	return parse_url( $url );
}

/**
 * Supply the native boolean primitive for the fixed false count_total input.
 *
 * @param bool $value Fixed fixture boolean.
 * @return bool Unchanged boolean.
 * @throws UnexpectedValueException For an unqualified input.
 */
function rest_sanitize_boolean( $value ): bool {
	if ( ! is_bool( $value ) ) {
		throw new UnexpectedValueException( 'Only the fixed native boolean input is qualified.' );
	}
	return $value;
}

/**
 * Record the unchanged xProfile discovery gate.
 *
 * @param string $component Requested component.
 * @return bool Whether the synthetic xProfile component is active.
 */
function bp_is_active( $component ): bool {
	$GLOBALS['biography_read_events'][] = array( 'active', $component );
	return 'xprofile' === $component;
}

/**
 * Return an already selected biography cell without formatting it.
 *
 * @param array $args Native provider arguments.
 * @return mixed Selected provider value.
 */
function bp_get_profile_field_data( $args ) {
	$GLOBALS['biography_read_events'][] = array( 'profile', $args );
	$value                              = $GLOBALS['biography_read_values'][ $args['user_id'] ];
	if ( 42 === $args['user_id'] ) {
		$GLOBALS['biography_read_stop'] = array( $GLOBALS['item_read_policy_state']['principal_reads'], count( $GLOBALS['wpdb']->queries ) );
	}
	return $value;
}

/**
 * Observe any native empty-value fallback.
 *
 * @param string $field WordPress field.
 * @param int    $user_id Explicit principal.
 * @return string Synthetic fallback biography.
 */
function get_the_author_meta( $field, $user_id ): string {
	$GLOBALS['biography_read_events'][] = array( 'description', $field, $user_id );
	return 'Fallback biography';
}

/**
 * Observe avatar work after accepted biographies only.
 *
 * @param array $args Native provider arguments.
 * @return string Synthetic absolute avatar URL.
 */
function bp_core_fetch_avatar( $args ): string {
	$GLOBALS['biography_read_events'][] = array( 'avatar', $args );
	return 'https://network.example/avatar/' . $args['item_id'] . '.jpg';
}

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- Standalone fixture keeps its bounded SQL dependency local.
/** Intercept only the two bounded read shapes absent from the shared SQL double. */
final class Biography_Item_Read_DB extends Item_Read_Policy_DB {
	/**
	 * Keep all other dispatch and diagnostics in the existing native fixture.
	 *
	 * @param string $query Prepared native SQL.
	 * @param mixed  $format Optional native format.
	 * @return array Selected rows.
	 */
	public function get_results( $query, $format = null ): array {
		$native = free_library_test_sql_unquote_identifiers( $query );
		if ( preg_match( '/^SELECT r\.item_id, r\.author_role, r\.display_name, a\.\* FROM wp_free_library_item_author_relationships r JOIN wp_free_library_authors a ON r\.author_id = a\.id WHERE r\.item_id IN \((2|1,2)\) ORDER BY r\.item_id ASC, r\.id ASC$/', $native, $matches ) ) {
			$this->queries[] = $query;
			return '2' === $matches[1] ? array( $this->authors[1] ) : $this->authors;
		}
		if ( str_starts_with( $native, 'SELECT DISTINCT i.* FROM wp_free_library_items i INNER JOIN wp_free_library_term_relationships AS tr_catalogue_type ON i.id = tr_catalogue_type.item_id INNER JOIN wp_free_library_terms AS t_catalogue_type ON tr_catalogue_type.term_id = t_catalogue_type.term_id WHERE ' ) && str_ends_with( $native, ' ORDER BY i.date_created DESC, i.id DESC LIMIT 2 OFFSET 0' ) ) {
			$this->queries[] = $query;
			return array( item_read_policy_item(), $this->item );
		}
		return parent::get_results( $query, $format );
	}
}

// phpcs:enable Universal.Files.SeparateFunctionsFromOO.Mixed

/**
 * Prepare two exact synthetic item/contributor tuples and fresh controls.
 *
 * @param mixed $value Second contributor's selected biography cell.
 * @return Free_Library_Item_Read_Service Real read service.
 */
function biography_read_reset( $value ): Free_Library_Item_Read_Service {
	item_read_policy_reset();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind only this isolated fixture database.
	$GLOBALS['wpdb']          = new Biography_Item_Read_DB();
	$GLOBALS['wpdb']->item    = item_read_policy_item(
		array(
			'id'   => 2,
			'slug' => 'second-item',
		)
	);
	$GLOBALS['wpdb']->authors = array();
	foreach ( array(
		1 => 41,
		2 => 42,
	) as $item_id => $user_id ) {
		$GLOBALS['wpdb']->authors[] = (object) array(
			'item_id'         => $item_id,
			'id'              => $user_id,
			'slug'            => 'author-' . $user_id,
			'name'            => 'Canonical author ' . $user_id,
			'author_type'     => 'network',
			'network_user_id' => $user_id,
			'entity_type'     => 'person',
			'author_role'     => 'author',
			'display_name'    => 'Credit ' . $user_id,
			'bio'             => 'Stored biography',
			'override_bio'    => false,
			'override_photo'  => false,
		);
	}
	$GLOBALS['item_read_policy_state']['options']['free_library_bp_bio_field_name'] = 'Biography';
	$GLOBALS['biography_read_values'] = array(
		41 => 'Accepted biography',
		42 => $value,
	);
	$GLOBALS['biography_read_events'] = array();
	bp_visibility_fixture_reset( 'Biography' );
	unset( $GLOBALS['biography_read_stop'] );
	return new Free_Library_Item_Read_Service();
}

/**
 * Require the fixed error instead of a partial item/list or a provider error.
 *
 * @param mixed  $result Actual read result.
 * @param string $label Selected entrypoint.
 */
function biography_read_assert_unavailable( $result, string $label ): void {
	item_read_policy_assert( is_wp_error( $result ) && 'catalogue_unavailable' === $result->get_error_code() && 'The catalogue is temporarily unavailable.' === $result->get_error_message() && array( 'status' => 503 ) === $result->get_error_data(), $label . ': only fixed unavailable escapes, without partial prefix or private provider data' );
	item_read_policy_assert( array( $GLOBALS['item_read_policy_state']['principal_reads'], count( $GLOBALS['wpdb']->queries ) ) === $GLOBALS['biography_read_stop'], $label . ': no policy principal reads or database enrichment follows the failed biography' );
	$avatars = array_values( array_filter( $GLOBALS['biography_read_events'], static fn( array $event ): bool => 'avatar' === $event[0] ) );
	item_read_policy_assert( ! array_filter( $avatars, static fn( array $event ): bool => 42 === $event[1]['item_id'] ), $label . ': failed author never reaches its avatar' );
}

try {
	foreach ( array( 'format', 'get_item', 'get_items' ) as $entrypoint ) {
		$service = biography_read_reset(
			new WP_Error(
				'private_provider_code',
				'private biography canary',
				array(
					'status' => 418,
					'secret' => true,
				)
			)
		);
		$result  = match ( $entrypoint ) {
			'format' => item_read_policy_invoke( $service, 'format_item_response', array( $GLOBALS['wpdb']->item, array(), array(), $GLOBALS['wpdb']->authors, array() ) ),
			'get_item' => $service->get_item( 2 ),
			'get_items' => $service->get_items(
				array(
					'per_page'    => 2,
					'count_total' => false,
				)
			),
		};
		biography_read_assert_unavailable( $result, $entrypoint );
		$expected_events = array();
		foreach ( 'get_item' === $entrypoint ? array( 42 ) : array( 41, 42 ) as $native_user_id ) {
			$expected_events[] = array( 'active', 'xprofile' );
			$expected_events[] = array(
				'profile',
				array(
					'field'   => 'Biography',
					'user_id' => $native_user_id,
				),
			);
			if ( 41 === $native_user_id ) {
				$expected_events[] = array(
					'avatar',
					array(
						'item_id' => 41,
						'type'    => 'full',
						'html'    => false,
					),
				);
			}
		}
		item_read_policy_assert( $expected_events === $GLOBALS['biography_read_events'], $entrypoint . ': exact native provider sequence stops on the failed biography after any successful prefix' );


		$service = biography_read_reset( 7 );
		$result  = match ( $entrypoint ) {
			'format' => item_read_policy_invoke( $service, 'format_item_response', array( $GLOBALS['wpdb']->item, array(), array(), $GLOBALS['wpdb']->authors, array() ) ),
			'get_item' => $service->get_item( 2 ),
			'get_items' => $service->get_items(
				array(
					'per_page'    => 2,
					'count_total' => false,
				)
			),
		};
		item_read_policy_assert( is_array( $result ), $entrypoint . ': restored supported biography returns the existing success shape' );
		$item   = 'get_items' === $entrypoint ? $result['data'][1] : $result;
		$author = $item['authors_full'][ 'get_item' === $entrypoint || 'get_items' === $entrypoint ? 0 : 1 ];
		item_read_policy_assert( '7' === $author['bio'] && 42 === $author['id'] && 'Canonical author 42' === $author['name'] && 'Credit 42' === $author['display_name'] && 'author' === $author['role'], $entrypoint . ': accepted scalar preserves formatting, canonical identity and relationship credit' );
		item_read_policy_assert(
			in_array(
				array(
					'profile',
					array(
						'field'   => 'Biography',
						'user_id' => 42,
					),
				),
				$GLOBALS['biography_read_events'],
				true
			),
			$entrypoint . ': provider uses the selected native field and explicit user'
		);
	}

	foreach ( array( 'format', 'get_item', 'get_items' ) as $entrypoint ) {
		$service = biography_read_reset( 7 );
		bp_visibility_fixture_choose( 42, 'adminsonly' );
		$result  = match ( $entrypoint ) {
			'format' => item_read_policy_invoke( $service, 'format_item_response', array( $GLOBALS['wpdb']->item, array(), array(), $GLOBALS['wpdb']->authors, array() ) ),
			'get_item' => $service->get_item( 2 ),
			'get_items' => $service->get_items(
				array(
					'per_page'    => 2,
					'count_total' => false,
				)
			),
		};
		$item   = 'get_items' === $entrypoint ? $result['data'][1] : $result;
		$author = $item['authors_full'][ 'format' === $entrypoint ? 1 : 0 ];
		item_read_policy_assert( is_array( $result ) && '' === $author['bio'], $entrypoint . ': hidden profile field prints no stored or fallback biography' );
		item_read_policy_assert( ! in_array( array( 'description', 'description', 42 ), $GLOBALS['biography_read_events'], true ), $entrypoint . ': hidden profile field never asks WordPress for a fallback description' );
		item_read_policy_assert(
			! array_filter(
				$GLOBALS['biography_read_events'],
				static fn( array $event ): bool => 'profile' === $event[0] && 42 === (int) $event[1]['user_id']
			),
			$entrypoint . ': hidden profile field skips the configured value provider'
		);
	}

	// The profile has no field with the configured name: the WordPress biography shows, as its own field allows.
	foreach ( array( 'public' => true, 'loggedin' => false ) as $level => $shown ) {
		$service = biography_read_reset( false );
		bp_visibility_fixture_reset( 'Another field' );
		bp_visibility_fixture_add_wordpress_biography( 'Bio (required) ', $level );
		bp_visibility_fixture_new_request();
		$author = $service->get_item( 2 )['authors_full'][0];
		item_read_policy_assert( $shown === in_array( array( 'description', 'description', 42 ), $GLOBALS['biography_read_events'], true ) && $shown === ( '' !== $author['bio'] ), "a configured field that does not exist: the WordPress biography is read and shown only where its own field is public ({$level})" );
	}
	bp_visibility_fixture_new_request();

	foreach ( array( 'format', 'get_item', 'get_items' ) as $entrypoint ) {
		$service = biography_read_reset( '' );
		$result  = match ( $entrypoint ) {
			'format' => item_read_policy_invoke( $service, 'format_item_response', array( $GLOBALS['wpdb']->item, array(), array(), $GLOBALS['wpdb']->authors, array() ) ),
			'get_item' => $service->get_item( 2 ),
			'get_items' => $service->get_items(
				array(
					'per_page'    => 2,
					'count_total' => false,
				)
			),
		};
		$item   = 'get_items' === $entrypoint ? $result['data'][1] : $result;
		$author = $item['authors_full'][ 'format' === $entrypoint ? 1 : 0 ];
		item_read_policy_assert( is_array( $result ) && 'Fallback biography' === $author['bio'], $entrypoint . ': visible empty profile field keeps the WordPress description fallback' );
		item_read_policy_assert( in_array( array( 'description', 'description', 42 ), $GLOBALS['biography_read_events'], true ), $entrypoint . ': visible empty profile field requests the WordPress description fallback' );
	}
} finally {
	item_read_policy_reset();
	unset( $GLOBALS['biography_read_values'], $GLOBALS['biography_read_events'], $GLOBALS['biography_read_stop'] );
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Standalone numeric assertion census, not browser output.
echo 'Item-read biography value regression passed (' . $GLOBALS['item_read_policy_assertions'] . " assertions).\n";
