<?php
/**
 * Complete policy response for the isolated version-TOC fixture.
 *
 * @package FreeLibraryTests
 */

/** Keep policy availability distinct from its allowed/denied decision. */
final class Free_Library_Policy_Service {

	/**
	 * Selected metadata decision for the current fixture case.
	 *
	 * @var bool
	 */
	public static bool $allowed = true;

	/**
	 * Preserve the current policy method's finite response shape.
	 *
	 * @param object $item  Current item, unused by this fixture.
	 * @param mixed  $token Opaque share context, unused by this fixture.
	 * @return array{allowed:bool} Complete metadata decision.
	 */
	public static function decide_item_metadata_view( $item, $token ): array {
		unset( $item, $token );
		return array( 'allowed' => self::$allowed );
	}
}
