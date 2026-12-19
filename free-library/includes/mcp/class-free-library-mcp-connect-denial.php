<?php
/**
 * Safe transport classification for optional MCP delegation.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Carry only a status and a challenge built from trusted configuration. */
final class Free_Library_MCP_Connect_Denial extends RuntimeException {
	/**
	 * Initialize one safe authorization failure.
	 *
	 * @param int         $status HTTP status.
	 * @param string|null $challenge Canonical OAuth challenge.
	 */
	public function __construct( public readonly int $status, public readonly ?string $challenge = null ) {
		parent::__construct( 503 === $status ? 'Delegated authorization is temporarily unavailable.' : 'Additional authorization is required for this operation.' );
	}
}
