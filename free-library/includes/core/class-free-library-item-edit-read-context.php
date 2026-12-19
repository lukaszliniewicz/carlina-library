<?php
/**
 * Request-local origin proof for existing item edit reads.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Retain the original WordPress database and actor without retaining grants.
 */
final class Free_Library_Item_Edit_Read_Context {

	/**
	 * Original WordPress-compatible database port.
	 *
	 * @var object
	 */
	private object $database;

	/**
	 * Original current WordPress actor, including anonymous zero.
	 *
	 * @var int
	 */
	private int $actor_id;

	/**
	 * Retain a captured origin for this edit read.
	 *
	 * @param object $database Original WordPress-compatible database port.
	 * @param int    $actor_id Original current actor identifier.
	 */
	private function __construct( object $database, int $actor_id ) {
		$this->database = $database;
		$this->actor_id = $actor_id;
	}

	/**
	 * Capture and prove the current WordPress read origin.
	 *
	 * @return self|WP_Error Captured origin or finite unavailability.
	 */
	public static function capture(): self|WP_Error {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return self::unavailable();
		}
		$database = $wpdb;
		try {
			$actor_id = get_current_user_id();
			$context  = new self( $database, $actor_id );
			$error    = $context->guard();
			return null !== $error ? $error : $context;
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Return the original database port even if a callback changes the global.
	 *
	 * @return object Captured WordPress-compatible port; read callers admit its required protocol.
	 */
	public function database(): object {
		return $this->database;
	}

	/**
	 * Return the captured actor without looking up a replacement principal.
	 *
	 * @return int Original current WordPress actor identifier.
	 */
	public function actor_id(): int {
		return $this->actor_id;
	}

	/**
	 * Reprove strict database identity and the current WordPress actor.
	 *
	 * @return WP_Error|null Finite unavailability when the origin changed.
	 */
	public function guard(): ?WP_Error {
		global $wpdb;
		try {
			$actor_id = get_current_user_id();
			if ( $wpdb !== $this->database || $actor_id !== $this->actor_id ) {
				return self::unavailable();
			}
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
		return null;
	}

	/**
	 * Delegate fresh edit admission to the existing explicit-principal helper.
	 *
	 * @param mixed $item_or_id Original item row or selector accepted by the helper.
	 * @return true|WP_Error Exact admission or the finite edit refusal.
	 */
	public function authorize( mixed $item_or_id ): true|WP_Error {
		$error = $this->guard();
		if ( null !== $error ) {
			return $error;
		}
		try {
			$allowed               = free_library_user_can_edit_item( $item_or_id, array(), $this->actor_id );
			$permission_diagnostic = $this->database->last_error ?? null;
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
		$error = $this->guard();
		if ( null !== $error ) {
			return $error;
		}
		if ( ! is_string( $permission_diagnostic ) || '' !== $permission_diagnostic ) {
			return self::unavailable();
		}
		if ( true !== $allowed ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to edit this item.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Return the existing finite catalogue-unavailable result.
	 *
	 * @return WP_Error Redacted origin failure.
	 */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'catalogue_unavailable', __( 'The catalogue is temporarily unavailable.', 'free-library' ), array( 'status' => 503 ) );
	}
}
