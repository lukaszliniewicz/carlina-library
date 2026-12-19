<?php
/**
 * Publish an explicit item feed action independently of bibliographic saves.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** An explicit feed action, independent of bibliographic persistence. */
final class Free_Library_Item_Activity_Command {
	/**
	 * Admit the exact revision-only command body.
	 *
	 * @param mixed $data Raw command payload.
	 * @return array{expected_revision:int}|WP_Error
	 */
	public static function normalize( $data ) {
		if ( ! is_array( $data ) || array( 'expected_revision' ) !== array_keys( $data ) || ! is_int( $data['expected_revision'] ) || $data['expected_revision'] < 1 ) {
			return new WP_Error( 'invalid_activity_command', __( 'Supply only a positive integer expected_revision.', 'free-library' ), array( 'status' => 400 ) );
		}
		return $data;
	}

	/**
	 * Report current eligibility without calling the activity provider.
	 *
	 * @param mixed $item_id Requested item identity before admission.
	 * @param mixed $data Raw command payload.
	 * @param mixed $actor_id Explicit principal before admission.
	 * @return array<string,mixed>|WP_Error
	 */
	public function preview( $item_id, $data, $actor_id ) {
		$item = $this->prepare( $item_id, $data, $actor_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		return $this->result( $item, $this->availability( $item ), true );
	}

	/**
	 * Publish under the item lock after repeating current authority.
	 *
	 * @param mixed $item_id Requested item identity before admission.
	 * @param mixed $data Raw command payload.
	 * @param mixed $actor_id Explicit principal before admission.
	 * @return array<string,mixed>|WP_Error
	 */
	public function publish( $item_id, $data, $actor_id ) {
		$normalized = self::normalize( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$lock = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			$item = $this->prepare( $item_id, $normalized, $actor_id );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$availability = $this->availability( $item );
			if ( 'eligible' !== $availability ) {
				return $this->result( $item, $availability );
			}
			$payload = $this->payload( $item );
			if ( is_wp_error( $payload ) ) {
				return $payload;
			}
			if ( false === $payload ) {
				return $this->result( $item, 'unavailable' );
			}
			// Repeat authority immediately before the external side effect.
			$current = $this->prepare( $item_id, $normalized, $actor_id );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			if ( 'eligible' !== $this->availability( $current ) ) {
				return $this->result( $current, $this->availability( $current ) );
			}
			try {
				$activity_id = Free_Library_Item_Activity_Adapter::publish_item_activity( $payload );
			} catch ( Throwable $error ) {
				return $this->result( $current, 'uncertain' );
			}
			$result = $this->result( $current, is_int( $activity_id ) && $activity_id > 0 ? 'published' : 'uncertain' );
			if ( 'published' === $result['outcome'] ) {
				$result['activity_id'] = $activity_id;
			}
			return $result;
		} finally {
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
		}
	}

	/**
	 * Admit the payload and revision against the existing raw authorized row.
	 *
	 * @param mixed $item_id Requested item identity before admission.
	 * @param mixed $data Raw command payload.
	 * @param mixed $actor_id Explicit principal before admission.
	 * @return mixed Existing item-command row or finite error; no row shape is asserted.
	 */
	private function prepare( $item_id, $data, $actor_id ) {
		$normalized = self::normalize( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$item = ( new Free_Library_Item_Command_Service() )->authorize_item( $item_id, $actor_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( (int) ( $item->content_revision ?? 0 ) !== $normalized['expected_revision'] ) {
			return new WP_Error( 'item_revision_conflict', __( 'The item was changed by another editor.', 'free-library' ), array( 'status' => 409 ) );
		}
		return $item;
	}

	/**
	 * Combine public activity eligibility with optional provider availability.
	 *
	 * @param mixed $item Existing raw authorized item row.
	 * @return 'eligible'|'ineligible'|'unavailable'
	 */
	private function availability( $item ) {
		if ( ! free_library_item_allows_public_activity( $item ) ) {
			return 'ineligible';
		}
		return Free_Library_Item_Activity_Adapter::can_publish_item_activity() ? 'eligible' : 'unavailable';
	}

	/**
	 * Construct the command's metadata-free result envelope.
	 *
	 * @param mixed  $item Existing raw authorized item row.
	 * @param string $outcome Finite command outcome chosen by this operation.
	 * @param bool   $preview Whether this is a side-effect-free preview.
	 * @return array<string,mixed>
	 */
	private function result( $item, $outcome, $preview = false ) {
		return array(
			'id'                      => (int) $item->id,
			'content_revision'        => (int) $item->content_revision,
			'command'                 => 'item_activity',
			'outcome'                 => $outcome,
			'preview'                 => $preview,
			'metadata_changed'        => false,
			'automatic_retry_allowed' => false,
			'repeat_semantics'        => 'An explicit repeated publication may create another activity entry.',
		);
	}

	/**
	 * Assemble only the established public feed payload, never a full item save.
	 *
	 * @param mixed $item Existing raw authorized item row.
	 * @return array<string,mixed>|false|WP_Error
	 */
	private function payload( $item ) {
		global $wpdb;
		$db               = Free_Library_Database::instance();
		$terms            = $db->get_table_name( 'terms' );
		$relationships    = $db->get_table_name( 'term_relationships' );
		$wpdb->last_error = '';
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Both tables come from the fixed Library table map; item ID is prepared.
			$type = $wpdb->get_var( $wpdb->prepare( "SELECT t.name FROM {$terms} t JOIN {$relationships} r ON t.term_id = r.term_id WHERE r.item_id = %d AND t.taxonomy = 'type' LIMIT 1", (int) $item->id ) );
		} catch ( Throwable $error ) {
			return new WP_Error( 'db_error', __( 'The activity type could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The activity type could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		try {
			$user_link = Free_Library_Item_Activity_Adapter::get_item_activity_actor_link( (int) $item->author_id );
		} catch ( Throwable $error ) {
			return false;
		}
		if ( ! is_string( $user_link ) || '' === trim( $user_link ) ) {
			return false;
		}
		$type_display = $type ? strtolower( $type ) : __( 'resource', 'free-library' );
		$action       = ! empty( $item->is_recommendation )
			? sprintf(
				/* translators: 1: linked creator name, 2: resource type. */
				__( '%1$s published a new %2$s recommendation', 'free-library' ),
				$user_link,
				$type_display
			)
			: sprintf(
				/* translators: 1: linked creator name, 2: resource type. */
				__( '%1$s published a new %2$s', 'free-library' ),
				$user_link,
				$type_display
			);
		return array(
			'user_id'      => (int) $item->author_id,
			'component'    => FREE_LIBRARY_PREFIX,
			'type'         => 'new_library_item',
			'action'       => $action,
			'content'      => '[free-library-activity-card item_id="' . (int) $item->id . '"]',
			'primary_link' => free_library_get_item_permalink( $item->id ),
			'item_id'      => (int) $item->id,
		);
	}
}
