<?php
/**
 * Finite WordPress error double for isolated PDF-preview fixtures.
 *
 * @package FreeLibraryTests
 */

/** Preserve code/message access without a WordPress bootstrap. */
final class WP_Error {

	/**
	 * Finite operation error code.
	 *
	 * @var string
	 */
	private string $code;

	/**
	 * Public operation error message.
	 *
	 * @var string
	 */
	private string $message;

	/**
	 * Bind the finite response fields.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 */
	public function __construct( string $code, string $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	/**
	 * Return the current error code.
	 *
	 * @return string Error code.
	 */
	public function get_error_code(): string {
		return $this->code;
	}

	/**
	 * Return the current error message.
	 *
	 * @return string Error message.
	 */
	public function get_error_message(): string {
		return $this->message;
	}
}
