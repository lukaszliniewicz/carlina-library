<?php
/**
 * Predicates for the type archetypes already used by the Library.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Define the existing type archetype vocabulary and predicates. */
class Free_Library_Type_Registry {
	const ARCH_SINGULAR  = 'singular';
	const ARCH_CONTAINER = 'container';
	const ARCH_UNIT      = 'unit';
	const ARCH_AUXILIARY = 'auxiliary';

	/**
	 * Check whether an archetype is the container value.
	 *
	 * @param string $archetype Type archetype value to check.
	 * @return bool Whether the value matches the container archetype.
	 */
	public static function is_container( $archetype ) {
		return self::ARCH_CONTAINER === $archetype;
	}

	/**
	 * Check whether an archetype permits auxiliary resources.
	 *
	 * @param string $archetype Type archetype value to check.
	 * @return bool Whether the value matches a supported auxiliary archetype.
	 */
	public static function can_have_auxiliary( $archetype ) {
		return in_array( $archetype, array( self::ARCH_SINGULAR, self::ARCH_UNIT ) );
	}
}
