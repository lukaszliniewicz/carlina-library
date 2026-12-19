<?php
/**
 * Minimal memory-request host for isolated upload lifecycle fixtures.
 *
 * No PHP limits change here. Native WordPress rehearsal proves the real context
 * filter, configured targets, process outcomes and removal semantics.
 *
 * @package FreeLibrary\Tests
 */

/**
 * Accept the isolated lifecycle fixture's temporary memory callback.
 *
 * @param string   $hook Memory context hook.
 * @param callable $callback Temporary callback.
 * @param int      $priority Callback priority.
 * @param int      $accepted_args Accepted argument count.
 * @return true
 */
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	unset( $hook, $callback, $priority, $accepted_args );
	return true;
}

/**
 * Accept removal without installing a global hook framework in this fixture.
 *
 * @param string   $hook Memory context hook.
 * @param callable $callback Temporary callback.
 * @param int      $priority Callback priority.
 * @return true
 */
function remove_filter( $hook, $callback, $priority = 10 ) {
	unset( $hook, $callback, $priority );
	return true;
}

/**
 * Leave the fixture's PHP process limit unchanged.
 *
 * @param string $context Processing memory context.
 * @return false No memory change is attempted by this isolated host.
 */
function wp_raise_memory_limit( $context = 'admin' ) {
	unset( $context );
	return false;
}
