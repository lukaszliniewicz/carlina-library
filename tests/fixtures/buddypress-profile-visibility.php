<?php
/**
 * BuddyPress 14's profile-field visibility functions, reduced to a fixture.
 *
 * The setting name, the level names and the rules follow
 * bp-xprofile/bp-xprofile-functions.php, including its two surprises: a field
 * whose owner never chose a level is missing from the hidden list, and viewer 0
 * means "whoever is signed in".
 *
 * State lives in $GLOBALS['bp_visibility_fixture']:
 * - fields:    field ID => array( 'name', 'default', 'allow_custom' )
 * - user_meta: user ID => meta key => value
 * - signed_in: ID of the signed-in user
 * - friends:   whether owner and viewer are friends
 * - moderator: whether the signed-in user may moderate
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
			),
		),
		'user_meta' => array(),
		'signed_in' => 0,
		'friends'   => false,
		'moderator' => false,
	);
}

function bp_visibility_fixture_choose( int $user_id, string $level ): void {
	$GLOBALS['bp_visibility_fixture']['user_meta'][ $user_id ]['bp_xprofile_visibility_levels'] = array( 55 => $level );
}

function xprofile_get_field_id_from_name( $field_name ) {
	foreach ( $GLOBALS['bp_visibility_fixture']['fields'] as $field_id => $field ) {
		if ( $field['name'] === $field_name ) {
			return $field_id;
		}
	}
	return null;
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
