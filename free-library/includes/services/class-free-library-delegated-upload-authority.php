<?php
/**
 * Explicit-principal policy at the delegated provider-byte boundary.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Re-read exact staged identities and reuse native upload/course policy. */
final class Free_Library_Delegated_Upload_Authority {
	/**
	 * Capture a canonical target before opening a provider session.
	 *
	 * @param string              $provider Drive or YouTube.
	 * @param bool                $private_pdf Private import workflow.
	 * @param array<string,mixed> $input Native upload data.
	 * @param int                 $actor Verified OAuth actor.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function target( string $provider, bool $private_pdf, array $input, int $actor ): array|WP_Error {
		try {
			if ( ! Free_Library_MCP_Connect_Adapter::account_eligible( $actor ) || ! in_array( $provider, array( 'drive', 'youtube' ), true ) ) {
				return self::denied();
			}
			$target = array(
				'private_pdf' => $private_pdf,
				'lms'         => null,
			);
			if ( $private_pdf ) {
				return 'drive' === $provider && free_library_is_editor_or_admin( $actor ) ? $target : self::denied();
			}
			if ( array_intersect( array_keys( $input ), array( 'lms_course_id', 'lms_entity_type', 'lms_entity_id' ) ) ) {
				$context = ( new Free_Library_REST_Uploads_Controller() )->preflight_delegated_upload( $input, $actor );
				if ( is_wp_error( $context ) ) {
					return $context;
				}
				if ( 'youtube' === $provider && ! in_array( $context['role'], array( 'main', 'dub' ), true ) ) {
					return self::denied();
				}
				$target['lms'] = $context;
			} elseif ( 'youtube' === $provider && ! free_library_is_editor_or_admin( $actor ) ) {
				return self::denied();
			}
			return $target;
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Recover the exact staged identity from a successful native response.
	 *
	 * @param string              $provider Expected provider.
	 * @param array<string,mixed> $result Native initiation or replay result.
	 * @return array{stage_id:int,provider_id:string}|WP_Error
	 */
	public static function identity( string $provider, array $result ): array|WP_Error {
		$stage_id = (int) ( $result['staged_file_id'] ?? $result['library_version_id'] ?? $result['staged_version_id'] ?? 0 );
		if ( 0 === $stage_id && 'youtube' === $provider ) {
			return array(
				'stage_id'    => 0,
				'provider_id' => '',
			);
		}
		foreach ( array( 'staged_file_id', 'library_version_id', 'staged_version_id' ) as $alias ) {
			if ( isset( $result[ $alias ] ) && (int) $result[ $alias ] !== $stage_id ) {
				return self::denied();
			}
		}
		$row = self::stage( $stage_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$reference = (string) ( $row->source_value ?? '' );
		if ( isset( $result['gdrive_id'] ) && $result['gdrive_id'] !== $reference ) {
			return self::denied();
		}
		return array(
			'stage_id'    => $stage_id,
			'provider_id' => $reference,
		);
	}

	/**
	 * Reprove the actor, workflow and exact pending stage on every chunk.
	 *
	 * @param array<string,mixed> $state App-authenticated internal state.
	 * @return true|WP_Error
	 */
	public static function check( array $state ): bool|WP_Error {
		try {
			$actor    = $state['actor'] ?? 0;
			$provider = $state['provider'] ?? '';
			$target   = $state['target'] ?? null;
			$identity = $state['identity'] ?? null;
			if ( ! is_int( $actor ) || ! Free_Library_MCP_Connect_Adapter::account_eligible( $actor )
				|| ! in_array( $provider, array( 'drive', 'youtube' ), true )
				|| ! is_array( $target ) || ! is_bool( $target['private_pdf'] ?? null ) || ! array_key_exists( 'lms', $target )
				|| ! is_array( $identity ) || ! is_int( $identity['stage_id'] ?? null ) || ! is_string( $identity['provider_id'] ?? null ) ) {
				return self::denied();
			}
			$private_pdf = $target['private_pdf'];
			$lms         = $target['lms'];
			if ( $private_pdf && ( 'drive' !== $provider || null !== $lms || ! free_library_is_editor_or_admin( $actor ) ) ) {
				return self::denied();
			}
			if ( null === $lms && 'youtube' === $provider && ! free_library_is_editor_or_admin( $actor ) ) {
				return self::denied();
			}
			if ( 0 === $identity['stage_id'] ) {
				return 'youtube' === $provider && null === $lms && ! $private_pdf && '' === $identity['provider_id'] ? true : self::denied();
			}
			$row = self::stage( $identity['stage_id'] );
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			if ( 0 !== (int) ( $row->item_id ?? -1 ) || (int) ( $row->author_id ?? 0 ) !== $actor
				|| 'pending' !== ( $row->readiness_status ?? null )
				|| ( 'drive' === $provider ? 'google_drive' : 'youtube' ) !== ( $row->source_type ?? null )
				|| (string) ( $row->source_value ?? '' ) !== $identity['provider_id']
				|| ( 'drive' === $provider && '' === $identity['provider_id'] )
				|| ( 'youtube' === $provider && '' !== $identity['provider_id'] ) ) {
				return self::denied();
			}
			$metadata = json_decode( (string) ( $row->source_metadata ?? '{}' ), true );
			if ( ! is_array( $metadata ) || ( $private_pdf && ( ! is_array( $metadata['mcp_private_import'] ?? null ) || 'staged' !== ( $metadata['mcp_private_import']['lifecycle'] ?? null ) ) ) ) {
				return self::denied();
			}
			if ( null === $lms ) {
				return ! array_key_exists( 'lms_upload_claim', $metadata ) && ! array_key_exists( 'lms_resource_copy_claim', $metadata ) ? true : self::denied();
			}
			return self::check_lms( $lms, $metadata, $row, $actor );
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Match session target and row claim, then repeat native course preflight.
	 *
	 * @param mixed               $target Stored course tuple.
	 * @param array<string,mixed> $metadata Current metadata.
	 * @param object              $row Current stage.
	 * @param int                 $actor Signed actor.
	 * @return true|WP_Error
	 */
	private static function check_lms( $target, array $metadata, object $row, int $actor ): bool|WP_Error {
		$claim = $metadata['lms_upload_claim'] ?? null;
		if ( ! is_array( $target ) || ! is_array( $claim ) || ( $claim['claimed_by_user_id'] ?? null ) !== $actor ) {
			return self::denied();
		}
		$fields = array( 'course_id', 'entity_type', 'entity_id', 'role', 'language_code', 'timeline_group', 'expected_revision', 'source_version_id' );
		foreach ( $fields as $field ) {
			if ( ! array_key_exists( $field, $target ) || ! array_key_exists( $field, $claim ) || $target[ $field ] !== $claim[ $field ] ) {
				return self::denied();
			}
		}
		if ( $row->version_role !== $target['role'] || $row->language_code !== $target['language_code'] || $row->timeline_group !== $target['timeline_group']
			|| (int) ( $row->source_version_id ?? 0 ) !== $target['source_version_id'] ) {
			return self::denied();
		}
		$input   = array(
			'lms_course_id'     => $target['course_id'],
			'lms_entity_type'   => $target['entity_type'],
			'lms_entity_id'     => $target['entity_id'],
			'version_role'      => $target['role'],
			'language_code'     => $target['language_code'],
			'timeline_group'    => $target['timeline_group'],
			'expected_revision' => $target['expected_revision'],
		);
		$context = ( new Free_Library_REST_Uploads_Controller() )->revalidate_delegated_upload( $input, $actor );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		foreach ( $fields as $field ) {
			if ( ! array_key_exists( $field, $context ) || $target[ $field ] !== $context[ $field ] ) {
				return self::denied();
			}
		}
		return true;
	}

	/**
	 * Read an exact current version without maintenance or provider I/O.
	 *
	 * @param int $stage_id Native staged version.
	 * @return object|WP_Error
	 */
	private static function stage( int $stage_id ): object {
		global $wpdb;
		try {
			if ( $stage_id < 1 ) {
				return self::denied();
			}
			$table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- This exact current authority read must not use a persistent cache.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $stage_id ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return self::unavailable();
			}
			return is_object( $row ) && (int) ( $row->id ?? 0 ) === $stage_id ? $row : self::denied();
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Deny a transfer without exposing stored state.
	 *
	 * @return WP_Error
	 */
	private static function denied(): WP_Error {
		return new WP_Error( 'free_library_delegated_upload_denied', 'This upload is no longer authorized.', array( 'status' => 403 ) );
	}

	/**
	 * Report unavailable current authority without provider details.
	 *
	 * @return WP_Error
	 */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'free_library_delegated_upload_unavailable', 'Upload authorization is unavailable.', array( 'status' => 503 ) );
	}
}
