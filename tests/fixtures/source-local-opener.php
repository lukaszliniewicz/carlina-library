<?php
/**
 * The opener of a test that has server folders only.
 *
 * @package FreeLibrary
 */

require_once dirname( __DIR__, 2 ) . '/free-library/includes/core/class-free-library-source-opener.php';

/**
 * An opener over one roots reader.
 *
 * @param callable $roots_reader Returns the roots reader.
 */
function source_local_opener( callable $roots_reader ): Free_Library_Source_Opener {
	return new Free_Library_Source_Opener(
		$roots_reader,
		static fn(): array => array( 'refusal' => 'key_unavailable' )
	);
}
