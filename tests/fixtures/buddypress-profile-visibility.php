<?php
/**
 * BuddyPress 14's profile-field visibility functions, reduced to a fixture.
 *
 * The setting name, the level names and the rules follow
 * bp-xprofile/bp-xprofile-functions.php, including its three surprises: a field
 * whose owner never chose a level is missing from the hidden list, viewer 0
 * means "whoever is signed in", and on a profile page the list of all fields
 * leaves out those hidden from the reader.
 *
 * State lives in $GLOBALS['bp_visibility_fixture']:
 * - fields:    field ID => array( 'name', 'default', 'allow_custom', 'type' )
 * - user_meta: user ID => meta key => value
 * - signed_in: ID of the signed-in user
 * - friends:   whether owner and viewer are friends
 * - moderator: whether the signed-in user may moderate
 * - unreadable: whether reading the profile's fields fails
 * - failing:   whether BuddyPress throws when asked for a field
 * - displayed: ID of the member whose profile page is open, 0 elsewhere
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

// WordPress itself, for the tests that do not already stand in for it.
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook_name, $value, ...$args ) {
		return $value;
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) {
		return true;
	}
}
if ( ! function_exists( 'remove_filter' ) ) {
	function remove_filter( $hook_name, $callback, $priority = 10 ) {
		return true;
	}
}
if ( ! function_exists( '__return_empty_array' ) ) {
	function __return_empty_array() {
		return array();
	}
}
if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return $GLOBALS['bp_visibility_fixture']['signed_in'];
	}
}

function bp_visibility_fixture_reset( string $field_name, array $state = array() ): void {
	$GLOBALS['bp_visibility_fixture'] = $state + array(
		'fields'    => array(
			55 => array(
				'name'         => $field_name,
				'default'      => 'public',
				'allow_custom' => 'allowed',
				'type'         => 'textarea',
			),
		),
		'user_meta' => array(),
		'signed_in' => 0,
		'friends'   => false,
		'moderator' => false,
		'displayed' => 0,
	);
}

function bp_visibility_fixture_choose( int $user_id, string $level, int $field_id = 55 ): void {
	$GLOBALS['bp_visibility_fixture']['user_meta'][ $user_id ]['bp_xprofile_visibility_levels'] = array( $field_id => $level );
}

/**
 * Add BuddyPress's own biography field, which edits the WordPress description.
 *
 * @param string $name  Field name.
 * @param string $level Default visibility.
 */
function bp_visibility_fixture_add_wordpress_biography( string $name, string $level ): void {
	$GLOBALS['bp_visibility_fixture']['fields'][13] = array(
		'name'         => $name,
		'default'      => $level,
		'allow_custom' => 'allowed',
		'type'         => 'wp-biography',
	);
}

/**
 * Forget the biography field the adapter looked up, as a new request would.
 */
function bp_visibility_fixture_new_request(): void {
	( new ReflectionProperty( 'Free_Library_Creator_Presentation_Adapter', 'wordpress_biography_field_id' ) )->setValue( null, null );
}

function bp_visibility_fixture_fail_if_told(): void {
	if ( ! empty( $GLOBALS['bp_visibility_fixture']['failing'] ) ) {
		throw new RuntimeException( 'BuddyPress failed.' );
	}
}

function xprofile_get_field_id_from_name( $field_name ) {
	bp_visibility_fixture_fail_if_told();
	foreach ( $GLOBALS['bp_visibility_fixture']['fields'] as $field_id => $field ) {
		if ( $field['name'] === $field_name ) {
			return $field_id;
		}
	}
	return null;
}

// BuddyPress answers an unknown ID with an empty field, not with null.
function xprofile_get_field( $field, $user_id = null, $get_data = true ) {
	$known = isset( $GLOBALS['bp_visibility_fixture']['fields'][ $field ] );
	return (object) array(
		'id'   => $known ? (int) $field : null,
		'type' => $known ? $GLOBALS['bp_visibility_fixture']['fields'][ $field ]['type'] : '',
	);
}

function bp_xprofile_get_groups( $args = array() ) {
	bp_visibility_fixture_fail_if_told();
	$GLOBALS['bp_visibility_fixture']['group_reads'] = ( $GLOBALS['bp_visibility_fixture']['group_reads'] ?? 0 ) + 1;
	$displayed = (int) ( ( $args['user_id'] ?? 0 ) ?: $GLOBALS['bp_visibility_fixture']['displayed'] );
	$hidden    = $displayed ? array_map( 'intval', bp_xprofile_get_hidden_fields_for_user( $displayed ) ) : array();
	if ( ! empty( $GLOBALS['bp_visibility_fixture']['unreadable'] ) ) {
		return array();
	}
	$listed    = array_values( array_diff( array_keys( $GLOBALS['bp_visibility_fixture']['fields'] ), $hidden ) );
	return array(
		(object) array(
			'id'     => 1,
			'fields' => array(),
		),
		(object) array(
			'id'     => 2,
			'fields' => array_map( 'xprofile_get_field', $listed ),
		),
	);
}

function xprofile_get_field_visibility_level( $field_id = 0, $user_id = 0 ) {
	$field = $GLOBALS['bp_visibility_fixture']['fields'][ $field_id ];
	$level = $GLOBALS['bp_visibility_fixture']['user_meta'][ $user_id ]['bp_xprofile_visibility_levels'][ $field_id ] ?? '';
	if ( 'disabled' === $field['allow_custom'] || '' === $level ) {
		$level = $field['default'];
	}
	return $level;
}

function bp_xprofile_get_hidden_field_types_for_user( $displayed_user_id = 0, $current_user_id = 0 ) {
	if ( ! $current_user_id ) {
		$levels = array( 'friends', 'loggedin', 'adminsonly' );
	} elseif ( $displayed_user_id === $current_user_id || $GLOBALS['bp_visibility_fixture']['moderator'] ) {
		$levels = array();
	} else {
		$levels = $GLOBALS['bp_visibility_fixture']['friends'] ? array( 'adminsonly' ) : array( 'friends', 'adminsonly' );
	}
	return apply_filters( 'bp_xprofile_get_hidden_field_types_for_user', $levels, $displayed_user_id, $current_user_id );
}

function bp_xprofile_get_hidden_fields_for_user( $displayed_user_id = 0, $current_user_id = 0 ) {
	if ( ! $current_user_id ) {
		$current_user_id = $GLOBALS['bp_visibility_fixture']['signed_in'];
	}
	$levels = $GLOBALS['bp_visibility_fixture']['user_meta'][ $displayed_user_id ]['bp_xprofile_visibility_levels'] ?? array();
	foreach ( $GLOBALS['bp_visibility_fixture']['fields'] as $field_id => $field ) {
		if ( 'disabled' === $field['allow_custom'] ) {
			$levels[ $field_id ] = $field['default'];
		}
	}
	$hidden = array_keys( array_intersect( $levels, bp_xprofile_get_hidden_field_types_for_user( $displayed_user_id, $current_user_id ) ) );
	return apply_filters( 'bp_xprofile_get_hidden_fields_for_user', $hidden, $displayed_user_id, $current_user_id );
}
