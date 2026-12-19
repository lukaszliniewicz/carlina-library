<?php
/**
 * Passive validation boundary for the versioned LMS authoring gateway.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Passive, versioned consumer of the host LMS authoring authority.
 *
 * Mutable LMS operations have a different lifecycle from published Library
 * projections. The adapter validates that boundary and fails closed when the
 * host gateway is absent. It never writes, registers hooks, exposes
 * database/provider fields, or caches authority decisions.
 */
final class Free_Library_LMS_Authoring_Adapter {
	public const CONTRACT_VERSION = 1;

	private const GATEWAY_CLASS = 'IARF_LMS_Library_Authoring_Gateway';

	private const OPERATIONS = array(
		'lms_item_create',
		'lms_item_group_hardening_bypass',
		'lms_staged_media_claim',
		'lms_localization_publish',
	);

	private const ALL_TABLES = array(
		'iarf_lms_courses',
		'iarf_lms_syllabus',
		'iarf_lms_attachments',
		'iarf_lms_course_languages',
		'iarf_lms_media_tracks',
		'iarf_lms_media_sources',
		'iarf_lms_course_revisions',
	);

	/**
	 * Validate upload context through the current authoring gateway.
	 *
	 * @param mixed $course_id Course identifier.
	 * @param mixed $entity_type Requested course, syllabus or attachment kind.
	 * @param mixed $entity_id Identifier within the requested entity kind.
	 * @param mixed $role Requested media role.
	 * @param mixed $language_code Requested media language.
	 * @param mixed $timeline_group Requested timeline group.
	 * @param mixed $expected_revision Course revision expected by the upload.
	 * @param mixed $user_id Explicit WordPress principal, or current when omitted.
	 * @return array<string,mixed>
	 */
	public static function preflight_media_upload( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null ) {
		$identity = self::media_identity( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision );
		$user_id  = self::media_user_id( $user_id );

		$gateway_presence = self::gateway_presence();
		if ( 'broken' === $gateway_presence ) {
			return self::media_result( 'unavailable', 'degraded', $identity, 0, 0, 'none' );
		}
		if ( 'present' === $gateway_presence ) {
			$gateway = self::gateway_state();
			if ( empty( $gateway['ready'] ) ) {
				return self::media_result( 'unavailable', $gateway['status'], $identity, 0, 0, 'none' );
			}
			try {
				$response = call_user_func(
					array( self::GATEWAY_CLASS, __FUNCTION__ ),
					$identity['course_id'],
					$identity['entity_type'],
					$identity['entity_id'],
					$identity['role'],
					$identity['language_code'],
					$identity['timeline_group'],
					$identity['expected_revision'],
					$user_id
				);
			} catch ( Throwable $error ) {
				return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
			}
			return self::normalize_media_response( $response, $identity, 'gateway' );
		}
		return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
	}

	/**
	 * Revalidate an already-staged upload without changing its frozen identity.
	 * Older healthy contract-v1 gateways retain strict-preflight behavior.
	 *
	 * @param mixed $course_id Course identity.
	 * @param mixed $entity_type Typed Native entity.
	 * @param mixed $entity_id Exact entity identity.
	 * @param mixed $role Media role.
	 * @param mixed $language_code Language identity.
	 * @param mixed $timeline_group Timeline identity.
	 * @param mixed $expected_revision Revision captured when staging began.
	 * @param mixed $user_id Current WordPress principal.
	 * @return array<string,mixed>
	 */
	public static function revalidate_media_upload( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null ) {
		$identity = self::media_identity( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision );
		$user_id  = self::media_user_id( $user_id );

		$gateway_presence = self::gateway_presence();
		if ( 'broken' === $gateway_presence ) {
			return self::media_result( 'unavailable', 'degraded', $identity, 0, 0, 'none' );
		}
		if ( 'present' === $gateway_presence ) {
			$gateway = self::gateway_state();
			if ( empty( $gateway['ready'] ) ) {
				return self::media_result( 'unavailable', $gateway['status'], $identity, 0, 0, 'none' );
			}

			$method_state = self::optional_gateway_method_state( self::GATEWAY_CLASS, 'revalidate_media_upload', 8 );
			if ( 'absent' === $method_state ) {
				return self::preflight_media_upload(
					$identity['course_id'],
					$identity['entity_type'],
					$identity['entity_id'],
					$identity['role'],
					$identity['language_code'],
					$identity['timeline_group'],
					$identity['expected_revision'],
					$user_id
				);
			}
			if ( 'callable' !== $method_state ) {
				return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
			}

			try {
				$response = self::invoke_optional_gateway_method(
					self::GATEWAY_CLASS,
					'revalidate_media_upload',
					array(
						$identity['course_id'],
						$identity['entity_type'],
						$identity['entity_id'],
						$identity['role'],
						$identity['language_code'],
						$identity['timeline_group'],
						$identity['expected_revision'],
						$user_id,
					)
				);
			} catch ( Throwable $error ) {
				return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
			}
			return self::normalize_media_revalidation_response( $response, $identity, 'gateway' );
		}
		return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
	}

	/**
	 * Authorize a mutable LMS media track. The Library caller must separately
	 * prove that its own version row is ready before serving bytes.
	 *
	 * @param mixed $course_id Course identifier.
	 * @param mixed $library_version_id Library working-media version identifier.
	 * @param mixed $user_id Explicit WordPress principal, or current when omitted.
	 * @return array<string,mixed>
	 */
	public static function authorize_working_media_read( $course_id, $library_version_id, $user_id = null ) {
		$course_id  = self::positive_id( $course_id );
		$version_id = self::positive_id( $library_version_id );
		$user_id    = self::user_id( $user_id );

		if ( $course_id < 1 || $version_id < 1 || $user_id < 1 ) {
			return self::working_result( 'deny', 'invalid_request', $course_id, $version_id, 'none' );
		}
		$gateway_presence = self::gateway_presence();
		if ( 'broken' === $gateway_presence ) {
			return self::working_result( 'unavailable', 'degraded', $course_id, $version_id, 'none' );
		}
		if ( 'present' === $gateway_presence ) {
			$gateway = self::gateway_state();
			if ( empty( $gateway['ready'] ) ) {
				return self::working_result( 'unavailable', $gateway['status'], $course_id, $version_id, 'none' );
			}
			try {
				$response = call_user_func( array( self::GATEWAY_CLASS, __FUNCTION__ ), $course_id, $version_id, $user_id );
			} catch ( Throwable $error ) {
				return self::working_result( 'unavailable', 'authorization_failed', $course_id, $version_id, 'none' );
			}
			return self::normalize_working_response( $response, $course_id, $version_id, 'gateway' );
		}
		return self::working_result( 'unavailable', 'authorization_failed', $course_id, $version_id, 'none' );
	}

	/**
	 * Authorize one newly persisted owned course attachment for a private copy.
	 *
	 * @param mixed $course_id Exact course identity.
	 * @param mixed $resource_id Exact attachment identity.
	 * @param mixed $user_id Current WordPress principal only.
	 * @return array<string,mixed>
	 */
	public static function authorize_resource_copy( $course_id, $resource_id, $user_id = null ) {
		$current  = (int) get_current_user_id();
		$actor    = null === $user_id ? $current : $user_id;
		$course   = is_int( $course_id ) && $course_id > 0 ? $course_id : 0;
		$resource = is_int( $resource_id ) && $resource_id > 0 ? $resource_id : 0;
		$result   = array(
			'decision'         => 'unavailable',
			'reason'           => 'authorization_failed',
			'course_id'        => $course,
			'resource_id'      => $resource,
			'contract_version' => 1,
			'source'           => 'none',
		);
		if ( $course < 1 || $resource < 1 || ! is_int( $actor ) || $actor < 1 || $actor !== $current ) {
			$result['decision'] = 'deny';
			$result['reason']   = 'invalid_request';
			return $result;
		}
		try {
			$state = self::gateway_state();
			if ( empty( $state['ready'] ) || ! self::public_static_method( self::GATEWAY_CLASS, __FUNCTION__, 3 ) ) {
				return $result;
			}
			$response = call_user_func( array( self::GATEWAY_CLASS, __FUNCTION__ ), $course, $resource, $actor );
			$pairs    = array(
				'allow'       => array( 'manager_allowed' ),
				'deny'        => array( 'invalid_request', 'course_not_found', 'resource_not_found', 'resource_not_owned', 'manager_required' ),
				'unavailable' => array( 'incompatible', 'schema_unready', 'migration_pending', 'degraded', 'resource_lookup_failed', 'authorization_failed' ),
			);
			if ( ! self::exact_keys( $response, array( 'decision', 'reason', 'course_id', 'resource_id', 'contract_version' ) )
				|| ! self::decision_reason_valid( $response, $pairs )
				|| 1 !== $response['contract_version'] || $course !== $response['course_id'] || $resource !== $response['resource_id'] ) {
				return $result;
			}
			$result['decision'] = $response['decision'];
			$result['reason']   = $response['reason'];
			$result['source']   = 'gateway';
		} catch ( Throwable $error ) {
			return $result;
		}
		return $result;
	}

	/**
	 * Authorize a staged copy's exact current course/resource/version binding.
	 *
	 * @param mixed $course_id Exact course identity.
	 * @param mixed $resource_id Exact attachment identity.
	 * @param mixed $library_version_id Exact staged copy version.
	 * @param mixed $user_id Explicit principal; current when omitted.
	 * @return array<string,mixed>
	 */
	public static function authorize_resource_copy_read( $course_id, $resource_id, $library_version_id, $user_id = null ) {
		$actor    = null === $user_id ? get_current_user_id() : $user_id;
		$course   = is_int( $course_id ) && $course_id > 0 ? $course_id : 0;
		$resource = is_int( $resource_id ) && $resource_id > 0 ? $resource_id : 0;
		$version  = is_int( $library_version_id ) && $library_version_id > 0 ? $library_version_id : 0;
		$result   = array(
			'decision'           => 'unavailable',
			'reason'             => 'authorization_failed',
			'course_id'          => $course,
			'resource_id'        => $resource,
			'library_version_id' => $version,
			'contract_version'   => 1,
			'source'             => 'none',
		);
		if ( $course < 1 || $resource < 1 || $version < 1 || ! is_int( $actor ) || $actor < 1 ) {
			$result['decision'] = 'deny';
			$result['reason']   = 'invalid_request';
			return $result;
		}
		try {
			$state = self::gateway_state();
			if ( empty( $state['ready'] ) || ! self::public_static_method( self::GATEWAY_CLASS, __FUNCTION__, 4 ) ) {
				return $result;
			}
			$response = call_user_func( array( self::GATEWAY_CLASS, __FUNCTION__ ), $course, $resource, $version, $actor );
			$pairs    = array(
				'allow'       => array( 'manager_allowed', 'translator_assigned' ),
				'deny'        => array( 'invalid_request', 'course_not_found', 'translator_not_assigned', 'working_source_not_found', 'working_source_unready', 'resource_not_found', 'resource_not_owned' ),
				'unavailable' => array( 'incompatible', 'schema_unready', 'migration_pending', 'degraded', 'authorization_failed', 'working_source_lookup_failed', 'resource_lookup_failed' ),
			);
			if ( ! self::exact_keys( $response, array( 'decision', 'reason', 'course_id', 'resource_id', 'library_version_id', 'contract_version' ) )
				|| ! self::decision_reason_valid( $response, $pairs ) || 1 !== $response['contract_version']
				|| $course !== $response['course_id'] || $resource !== $response['resource_id'] || $version !== $response['library_version_id'] ) {
				return $result;
			}
			$result['decision'] = $response['decision'];
			$result['reason']   = $response['reason'];
			$result['source']   = 'gateway';
		} catch ( Throwable $error ) {
			return $result;
		}
		return $result;
	}

	/**
	 * Optional preview authority; never substitutes normal working authority.
	 *
	 * @param mixed $course_id Course identifier.
	 * @param mixed $library_version_id Canonical version identifier.
	 * @param mixed $user_id Explicit principal.
	 * @return array<string,mixed>
	 */
	public static function authorize_working_preview_media_read( $course_id, $library_version_id, $user_id = null ) {
		$course_id  = self::media_positive_id( $course_id );
		$version_id = self::media_positive_id( $library_version_id );
		try {
			$user_id = self::media_user_id( $user_id );
			if ( $course_id < 1 || $version_id < 1 || $user_id < 1 ) {
				return self::working_result( 'deny', 'invalid_request', $course_id, $version_id, 'none' );
			}
			$gateway = self::gateway_state();
			if ( empty( $gateway['ready'] ) ) {
				return self::working_result( 'unavailable', $gateway['status'], $course_id, $version_id, 'none' );
			}
			if ( ! self::public_static_method( self::GATEWAY_CLASS, __FUNCTION__, 3 ) || ( new ReflectionMethod( self::GATEWAY_CLASS, __FUNCTION__ ) )->getNumberOfRequiredParameters() > 2 ) {
				return self::working_result( 'unavailable', 'preview_authority_unavailable', $course_id, $version_id, 'none' );
			}
			$response = call_user_func( array( self::GATEWAY_CLASS, __FUNCTION__ ), $course_id, $version_id, $user_id );
			$pairs    = array(
				'allow'       => array( 'preview_allowed' ),
				'deny'        => array( 'invalid_request', 'course_not_found', 'working_source_not_found', 'working_source_unready', 'preview_forbidden' ),
				'unavailable' => array( 'incompatible', 'schema_unready', 'migration_pending', 'degraded', 'working_source_lookup_failed', 'authorization_failed', 'preview_authority_unavailable' ),
			);
			$keys     = array( 'decision', 'reason', 'course_id', 'library_version_id', 'contract_version' );
			if ( ! self::exact_keys( $response, $keys ) || self::CONTRACT_VERSION !== $response['contract_version'] || ! self::decision_reason_valid( $response, $pairs )
				|| ! is_int( $response['course_id'] ) || $course_id !== $response['course_id']
				|| ! is_int( $response['library_version_id'] ) || $version_id !== $response['library_version_id'] ) {
				return self::working_result( 'unavailable', 'authorization_failed', $course_id, $version_id, 'none' );
			}
			return self::working_result( $response['decision'], $response['reason'], $course_id, $version_id, 'gateway' );
		} catch ( Throwable $error ) {
			return self::working_result( 'unavailable', 'preview_authority_unavailable', $course_id, $version_id, 'none' );
		}
	}

	/**
	 * Reprove one host-prepared source revision without inferring upload ownership.
	 *
	 * This optional contract-v1 extension is required only by the source-revision
	 * operation. An older gateway remains usable for its existing operations.
	 *
	 * @param mixed $prepared_revision_id Exact host journal identity.
	 * @param mixed $revision_key Existing cross-plugin idempotency identity.
	 * @param mixed $user_id Explicit positive WordPress principal.
	 * @return array<string,mixed> Finite authority; provider and storage identities never cross it.
	 */
	public static function authorize_source_subtitle_revision( $prepared_revision_id, $revision_key, $user_id = null ) {
		$revision_id = self::media_positive_id( $prepared_revision_id );
		$result      = static function ( string $decision, string $reason, ?array $identity = null, string $source = 'none' ) use ( $revision_id ): array {
			return array(
				'decision'             => $decision,
				'reason'               => $reason,
				'prepared_revision_id' => $revision_id,
				'identity'             => $identity,
				'contract_version'     => 1,
				'source'               => $source,
			);
		};
		try {
			$principal = self::media_user_id( $user_id );
			$ambient   = get_current_user_id();
			if ( $revision_id < 1 || $principal < 1 || $ambient !== $principal || ! is_string( $revision_key )
				|| 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9:_-]{15,190}$/D', $revision_key ) ) {
				return $result( 'deny', 'invalid_request' );
			}
			$gateway = self::gateway_state();
			if ( get_current_user_id() !== $ambient ) {
				return $result( 'unavailable', 'authorization_failed' );
			}
			if ( ! $gateway['ready'] ) {
				return $result( 'unavailable', $gateway['status'] );
			}
			if ( ! self::public_static_method( self::GATEWAY_CLASS, __FUNCTION__, 3 )
				|| ( new ReflectionMethod( self::GATEWAY_CLASS, __FUNCTION__ ) )->getNumberOfRequiredParameters() > 2 ) {
				return $result( 'unavailable', 'source_revision_unavailable' );
			}
			$response = call_user_func( array( self::GATEWAY_CLASS, __FUNCTION__ ), $revision_id, $revision_key, $principal );
			$pairs    = array(
				'allow'       => array( 'prepared_source_authorized' ),
				'deny'        => array( 'invalid_request', 'actor_mismatch', 'revision_not_found', 'revision_not_prepared', 'context_changed', 'policy_denied' ),
				'unavailable' => array( 'incompatible', 'schema_unready', 'migration_pending', 'degraded', 'source_revision_lookup_failed', 'authorization_failed', 'source_revision_unavailable' ),
			);
			if ( get_current_user_id() !== $ambient
				|| ! self::exact_keys( $response, array( 'decision', 'reason', 'prepared_revision_id', 'identity', 'contract_version' ) )
				|| ! self::decision_reason_valid( $response, $pairs ) || self::CONTRACT_VERSION !== $response['contract_version']
				|| $revision_id !== $response['prepared_revision_id'] ) {
				return $result( 'unavailable', 'authorization_failed' );
			}
			if ( 'allow' === $response['decision'] ) {
				if ( ! self::source_revision_identity_valid( $response['identity'] ) ) {
					return $result( 'unavailable', 'authorization_failed' );
				}
				return $result( 'allow', $response['reason'], $response['identity'], 'gateway' );
			}
			if ( null !== $response['identity'] ) {
				return $result( 'unavailable', 'authorization_failed' );
			}
			return $result( $response['decision'], $response['reason'], null, 'gateway' );
		} catch ( Throwable $error ) {
			return $result( 'unavailable', 'source_revision_unavailable' );
		}
	}

	/**
	 * Admit only an exact, normalized operation identity from the current gateway.
	 *
	 * @param mixed $identity Gateway identity.
	 * @return bool Whether the complete identity has its native contract types.
	 */
	private static function source_revision_identity_valid( $identity ): bool {
		$keys = array( 'course_id', 'track_id', 'media_source_id', 'library_item_id', 'predecessor_version_id', 'expected_source_hash', 'source_language_code', 'target_language_code', 'timeline_group', 'expected_content_revision', 'entity_type', 'entity_id' );
		if ( ! self::exact_keys( $identity, $keys ) ) {
			return false;
		}
		foreach ( array( 'course_id', 'track_id', 'media_source_id', 'predecessor_version_id', 'expected_content_revision', 'entity_id' ) as $field ) {
			if ( ! is_int( $identity[ $field ] ) || $identity[ $field ] < 1 ) {
				return false;
			}
		}
		if ( ! self::nonnegative_int( $identity['library_item_id'] ) || ! is_string( $identity['expected_source_hash'] )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/D', $identity['expected_source_hash'] )
			|| ! in_array( $identity['entity_type'], array( 'course', 'syllabus', 'attachment' ), true )
			|| ( 'course' === $identity['entity_type'] && $identity['entity_id'] !== $identity['course_id'] ) ) {
			return false;
		}
		foreach ( array( 'source_language_code', 'target_language_code' ) as $field ) {
			if ( ! is_string( $identity[ $field ] ) || '' === $identity[ $field ] || self::language( $identity[ $field ] ) !== $identity[ $field ] ) {
				return false;
			}
		}
		return is_string( $identity['timeline_group'] ) && '' !== $identity['timeline_group'] && strlen( $identity['timeline_group'] ) <= 64
			&& self::normalize_key( $identity['timeline_group'] ) === $identity['timeline_group'];
	}

	/**
	 * Return LMS references which protect Library versions/items from deletion.
	 *
	 * @param mixed $library_version_ids Library version identifiers whose LMS references must be inspected.
	 * @param mixed $library_item_ids Library item identifiers whose LMS references must be inspected.
	 * @return array<string,mixed>
	 */
	public static function inspect_library_reference_deletion( $library_version_ids, $library_item_ids = array() ) {
		$versions_valid = is_array( $library_version_ids );
		$items_valid    = is_array( $library_item_ids );
		$versions       = $versions_valid ? self::id_list( $library_version_ids ) : array();
		$items          = $items_valid ? self::id_list( $library_item_ids ) : array();
		if ( ! $versions_valid || ! $items_valid ) {
			return self::deletion_result( 'unavailable', 'reference_lookup_failed', array(), array(), 'none' );
		}
		if ( ! $versions && ! $items ) {
			return self::deletion_result( 'allow', 'no_references_requested', array(), array(), 'none' );
		}
		$gateway_presence = self::gateway_presence();
		if ( 'broken' === $gateway_presence ) {
			return self::deletion_result( 'unavailable', 'degraded', array(), array(), 'none' );
		}
		if ( 'present' === $gateway_presence ) {
			$gateway = self::gateway_state();
			if ( empty( $gateway['ready'] ) ) {
				return self::deletion_result( 'unavailable', $gateway['status'], array(), array(), 'none' );
			}
			try {
				$response = call_user_func( array( self::GATEWAY_CLASS, __FUNCTION__ ), $versions, $items );
			} catch ( Throwable $error ) {
				return self::deletion_result( 'unavailable', 'reference_lookup_failed', array(), array(), 'none' );
			}
			return self::normalize_deletion_response( $response, $versions, $items, 'gateway' );
		}
		if ( 'neutral' === self::network_integration_state() ) {
			return self::deletion_result( 'allow', 'no_references', array(), array(), 'none' );
		}
		return self::deletion_result( 'unavailable', 'reference_lookup_failed', array(), array(), 'none' );
	}

	/**
	 * Validate a bounded LMS upload claim without granting durable ownership.
	 *
	 * @param mixed $claim Course and typed-entity claim to inspect.
	 * @return array<string,mixed>
	 */
	public static function validate_recoverable_upload_claim( $claim ) {
		$claim_valid = self::exact_keys( $claim, array( 'course_id', 'entity_id', 'entity_type' ) );
		$claim       = is_array( $claim ) ? $claim : array();
		$normalized  = array(
			'course_id'   => self::positive_id( $claim['course_id'] ?? 0 ),
			'entity_id'   => self::positive_id( $claim['entity_id'] ?? 0 ),
			'entity_type' => self::normalize_key( $claim['entity_type'] ?? '' ),
		);
		$valid       = $claim_valid && $normalized['course_id'] > 0 && $normalized['entity_id'] > 0 && in_array( $normalized['entity_type'], array( 'course', 'syllabus', 'attachment' ), true );
		if ( ! $valid ) {
			return self::claim_result( 'invalid', 'invalid_claim', $normalized, 'none' );
		}
		$gateway_presence = self::gateway_presence();
		if ( 'broken' === $gateway_presence ) {
			return self::claim_result( 'unavailable', 'degraded', $normalized, 'none' );
		}
		if ( 'present' === $gateway_presence ) {
			$gateway = self::gateway_state();
			if ( empty( $gateway['ready'] ) ) {
				return self::claim_result( 'unavailable', $gateway['status'], $normalized, 'none' );
			}
			try {
				$response = call_user_func( array( self::GATEWAY_CLASS, __FUNCTION__ ), $normalized );
			} catch ( Throwable $error ) {
				return self::claim_result( 'unavailable', 'claim_lookup_failed', $normalized, 'none' );
			}
			return self::normalize_claim_response( $response, $normalized, 'gateway' );
		}
		return self::claim_result( 'unavailable', 'claim_lookup_failed', $normalized, 'none' );
	}

	/**
	 * Authorize one of the finite legacy global LMS authoring operations.
	 *
	 * @param mixed $action Requested global LMS authoring operation.
	 * @param mixed $user_id Explicit WordPress principal, or current when omitted.
	 * @return array<string,mixed>
	 */
	public static function authorize_library_operation( $action, $user_id = null ) {
		$action  = self::normalize_key( $action );
		$user_id = self::user_id( $user_id );
		if ( ! in_array( $action, self::OPERATIONS, true ) || $user_id < 1 ) {
			return self::operation_result( 'deny', 'invalid_operation', $action, 'none' );
		}
		$gateway_presence = self::gateway_presence();
		if ( 'broken' === $gateway_presence ) {
			return self::operation_result( 'unavailable', 'degraded', $action, 'none' );
		}
		if ( 'present' === $gateway_presence ) {
			$gateway = self::gateway_state();
			if ( empty( $gateway['ready'] ) ) {
				return self::operation_result( 'unavailable', $gateway['status'], $action, 'none' );
			}
			try {
				$response = call_user_func( array( self::GATEWAY_CLASS, __FUNCTION__ ), $action, $user_id );
			} catch ( Throwable $error ) {
				return self::operation_result( 'unavailable', 'authorization_failed', $action, 'none' );
			}
			return self::normalize_operation_response( $response, $action, 'gateway' );
		}
		return self::operation_result( 'unavailable', 'authorization_failed', $action, 'none' );
	}

	/**
	 * Distinguish present, absent and throwing gateway class lookups.
	 *
	 * @return 'present'|'absent'|'broken'
	 */
	private static function gateway_presence() {
		try {
			return class_exists( self::GATEWAY_CLASS ) ? 'present' : 'absent';
		} catch ( Throwable $error ) {
			return 'broken';
		}
	}

	/**
	 * Validate the gateway version, method declarations and readiness result.
	 *
	 * @return array{ready:bool,status:string}
	 */
	private static function gateway_state() {
		if ( 'present' !== self::gateway_presence() ) {
			return array(
				'ready'  => false,
				'status' => 'degraded',
			);
		}
		try {
			if ( ! defined( self::GATEWAY_CLASS . '::CONTRACT_VERSION' ) || self::CONTRACT_VERSION !== constant( self::GATEWAY_CLASS . '::CONTRACT_VERSION' ) ) {
				return array(
					'ready'  => false,
					'status' => 'degraded',
				);
			}
			$methods = array(
				'contract_version'                   => 0,
				'readiness'                          => 0,
				'preflight_media_upload'             => 8,
				'authorize_working_media_read'       => 3,
				'inspect_library_reference_deletion' => 2,
				'validate_recoverable_upload_claim'  => 1,
				'authorize_library_operation'        => 2,
			);
			foreach ( $methods as $method => $arity ) {
				if ( ! self::public_static_method( self::GATEWAY_CLASS, $method, $arity ) ) {
					return array(
						'ready'  => false,
						'status' => 'degraded',
					);
				}
			}
			if ( self::CONTRACT_VERSION !== call_user_func( array( self::GATEWAY_CLASS, 'contract_version' ) ) ) {
				return array(
					'ready'  => false,
					'status' => 'degraded',
				);
			}
			$readiness = call_user_func( array( self::GATEWAY_CLASS, 'readiness' ) );
			$expected  = array( 'ready', 'status', 'reason', 'installed_db_version', 'required_db_version', 'contract_version' );
			if ( ! self::exact_keys( $readiness, $expected ) || ! is_bool( $readiness['ready'] ) || ! is_string( $readiness['status'] ) || ! is_string( $readiness['reason'] ) || ! is_string( $readiness['installed_db_version'] ) || ! is_string( $readiness['required_db_version'] ) || ! is_int( $readiness['contract_version'] ) || self::CONTRACT_VERSION !== $readiness['contract_version'] ) {
				return array(
					'ready'  => false,
					'status' => 'degraded',
				);
			}
			$pairs = array(
				'ready'             => array( 'ready' ),
				'incompatible'      => array( 'service_unavailable', 'service_incompatible' ),
				'schema_unready'    => array( 'db_version_behind', 'schema_missing' ),
				'migration_pending' => array( 'migration_pending' ),
				'degraded'          => array( 'runtime_unavailable', 'database_unavailable', 'readiness_failed' ),
			);
			if ( ! isset( $pairs[ $readiness['status'] ] ) || ! in_array( $readiness['reason'], $pairs[ $readiness['status'] ], true ) ) {
				return array(
					'ready'  => false,
					'status' => 'degraded',
				);
			}
			if ( 'ready' === $readiness['status'] ) {
				return true === $readiness['ready']
					? array(
						'ready'  => true,
						'status' => 'ready',
					)
					: array(
						'ready'  => false,
						'status' => 'degraded',
					);
			}
			if ( true === $readiness['ready'] ) {
				return array(
					'ready'  => false,
					'status' => 'degraded',
				);
			}
			return array(
				'ready'  => false,
				'status' => $readiness['status'],
			);
		} catch ( Throwable $error ) {
			return array(
				'ready'  => false,
				'status' => 'degraded',
			);
		}
	}

	/**
	 * Distinguish a provably neutral installation from one with host markers.
	 *
	 * Only deletion may treat `neutral` as no references. Any marker or failed
	 * probe is `present`/`uncertain` and therefore cannot authorize deletion.
	 *
	 * @return 'neutral'|'present'|'uncertain'
	 */
	private static function network_integration_state() {
		global $wpdb;
		try {
			foreach ( self::network_marker_classes() as $class ) {
				if ( class_exists( $class, false ) ) {
					return 'present';
				}
			}
			if ( function_exists( 'iarf_user_can_manage_lms_courses' ) || ! function_exists( 'get_option' ) ) {
				return function_exists( 'iarf_user_can_manage_lms_courses' ) ? 'present' : 'uncertain';
			}

			$missing = new stdClass();
			foreach ( array( 'iarf_lms_db_version', 'iarf_lms_localization_migration_pending', 'iarf_lms_state_migration_pending', 'iarf_lms_learning_migration_pending' ) as $option ) {
				if ( get_option( $option, $missing ) !== $missing ) {
					return 'present';
				}
			}

			if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || '' === (string) $wpdb->prefix || ! is_callable( array( $wpdb, 'prepare' ) ) || ! is_callable( array( $wpdb, 'get_var' ) ) ) {
				return 'uncertain';
			}
			foreach ( self::ALL_TABLES as $suffix ) {
				$table = (string) $wpdb->prefix . $suffix;
				$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
				if ( ! empty( $wpdb->last_error ) ) {
					return 'uncertain';
				}
				if ( $found === $table ) {
					return 'present';
				}
				if ( null !== $found ) {
					return 'uncertain';
				}
			}
			return 'neutral';
		} catch ( Throwable $error ) {
			return 'uncertain';
		}
	}

	/**
	 * Validate a preflight response against its requested media identity.
	 *
	 * @param mixed               $response Untrusted gateway preflight response.
	 * @param array<string,mixed> $identity Normalized media identity expected in the response.
	 * @param mixed               $source Authority source label.
	 * @return array<string,mixed>
	 */
	private static function normalize_media_response( $response, array $identity, $source ) {
		$expected = array( 'decision', 'reason', 'source_version_id', 'current_revision', 'contract_version', 'course_id', 'entity_type', 'entity_id', 'role', 'language_code', 'timeline_group', 'expected_revision' );
		$pairs    = array(
			'allow'       => array( 'policy_allowed' ),
			'deny'        => array( 'invalid_request', 'course_not_found', 'policy_denied', 'context_invalid', 'source_version_required', 'media_upload_context_required', 'invalid_localization_entity', 'localization_entity_not_found', 'invalid_media_role', 'course_media_language_required', 'expected_revision_required', 'course_revision_conflict' ),
			'unavailable' => array( 'incompatible', 'schema_unready', 'migration_pending', 'degraded', 'source_version_lookup_failed', 'authorization_failed' ),
		);
		if ( ! self::exact_keys( $response, $expected ) || ! is_int( $response['contract_version'] ) || self::CONTRACT_VERSION !== $response['contract_version'] || ! self::decision_reason_valid( $response, $pairs ) || ! self::same_media_identity( $response, $identity ) || ! self::nonnegative_int( $response['source_version_id'] ?? null ) || ! self::nonnegative_int( $response['current_revision'] ?? null ) ) {
			return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
		}
		if ( 'allow' === $response['decision'] && ( true !== ( $identity['valid'] ?? null ) || $response['current_revision'] !== $identity['expected_revision'] || 0 !== $response['source_version_id'] ) ) {
			return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
		}
		if ( 'allow' !== $response['decision'] && 0 !== $response['source_version_id'] ) {
			return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
		}
		if ( 'allow' !== $response['decision'] ) {
			$revision_reason = in_array( $response['reason'], array( 'expected_revision_required', 'course_revision_conflict' ), true );
			if ( $revision_reason && $response['current_revision'] < 1 ) {
				return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
			}
			if ( ! $revision_reason && 0 !== $response['current_revision'] ) {
				return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
			}
			if ( 'course_revision_conflict' === $response['reason'] && ( $identity['expected_revision'] < 1 || $response['current_revision'] === $identity['expected_revision'] ) ) {
				return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
			}
			if ( 'expected_revision_required' === $response['reason'] ) {
				return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
			}
		}
		return self::media_result( $response['decision'], $response['reason'], $identity, $response['source_version_id'], $response['current_revision'], $source );
	}

	/**
	 * Validate the optional continuation response without rebinding its claim.
	 *
	 * @param mixed               $response Peer response.
	 * @param array<string,mixed> $identity Frozen claim identity.
	 * @param mixed               $source Authority source.
	 * @return array<string,mixed>
	 */
	private static function normalize_media_revalidation_response( $response, array $identity, $source ) {
		$expected = array( 'decision', 'reason', 'source_version_id', 'current_revision', 'contract_version', 'course_id', 'entity_type', 'entity_id', 'role', 'language_code', 'timeline_group', 'expected_revision' );
		$pairs    = array(
			'allow'       => array( 'policy_allowed' ),
			'deny'        => array( 'invalid_request', 'course_not_found', 'policy_denied', 'context_invalid', 'source_version_required', 'media_upload_context_required', 'invalid_localization_entity', 'localization_entity_not_found', 'invalid_media_role', 'course_media_language_required', 'expected_revision_required', 'course_revision_conflict' ),
			'unavailable' => array( 'incompatible', 'schema_unready', 'migration_pending', 'degraded', 'source_version_lookup_failed', 'authorization_failed' ),
		);
		if ( ! self::exact_keys( $response, $expected ) || ! is_int( $response['contract_version'] ) || self::CONTRACT_VERSION !== $response['contract_version'] || ! self::decision_reason_valid( $response, $pairs ) || ! self::same_media_identity( $response, $identity ) || ! self::nonnegative_int( $response['source_version_id'] ?? null ) || ! self::nonnegative_int( $response['current_revision'] ?? null ) ) {
			return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
		}
		if ( 'allow' === $response['decision'] ) {
			if ( true !== ( $identity['valid'] ?? null ) || $identity['expected_revision'] < 1 || $response['current_revision'] < $identity['expected_revision'] || $response['current_revision'] < 1 ) {
				return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
			}
		} elseif ( 0 !== $response['source_version_id'] || 0 !== $response['current_revision'] ) {
			return self::media_result( 'unavailable', 'authorization_failed', $identity, 0, 0, 'none' );
		}
		return self::media_result( $response['decision'], $response['reason'], $identity, $response['source_version_id'], $response['current_revision'], $source );
	}

	/**
	 * Validate working-media authority for the requested course and version.
	 *
	 * @param mixed $response Untrusted working-media authority response.
	 * @param mixed $course_id Expected course identifier.
	 * @param mixed $version_id Expected Library version identifier.
	 * @param mixed $source Authority source label.
	 * @return array<string,mixed>
	 */
	private static function normalize_working_response( $response, $course_id, $version_id, $source ) {
		$expected = array( 'decision', 'reason', 'course_id', 'library_version_id', 'contract_version' );
		$pairs    = array(
			'allow'       => array( 'manager_allowed', 'translator_assigned' ),
			'deny'        => array( 'invalid_request', 'course_not_found', 'working_source_not_found', 'working_source_unready', 'translator_not_assigned' ),
			'unavailable' => array( 'incompatible', 'schema_unready', 'migration_pending', 'degraded', 'working_source_lookup_failed', 'authorization_failed' ),
		);
		if ( ! self::exact_keys( $response, $expected ) || ! is_int( $response['contract_version'] ) || self::CONTRACT_VERSION !== $response['contract_version'] || ! self::decision_reason_valid( $response, $pairs ) || ! is_int( $response['course_id'] ) || ! is_int( $response['library_version_id'] ) || $response['course_id'] !== $course_id || $response['library_version_id'] !== $version_id ) {
			return self::working_result( 'unavailable', 'authorization_failed', $course_id, $version_id, 'none' );
		}
		return self::working_result( $response['decision'], $response['reason'], $course_id, $version_id, $source );
	}

	/**
	 * Validate deletion references against the requested Library identifiers.
	 *
	 * @param mixed          $response Untrusted LMS reference response.
	 * @param array<int,int> $versions Requested Library version identifiers.
	 * @param array<int,int> $items Requested Library item identifiers.
	 * @param mixed          $source Authority source label.
	 * @return array<string,mixed>
	 */
	private static function normalize_deletion_response( $response, array $versions, array $items, $source ) {
		$expected = array( 'decision', 'reason', 'library_version_ids', 'library_item_ids', 'working_media_source_ids', 'working_media_track_ids', 'published_revision_ids', 'published_course_ids', 'contract_version' );
		$pairs    = array(
			'allow'       => array( 'no_references_requested', 'no_references' ),
			'blocked'     => array( 'lms_reference_exists' ),
			'unavailable' => array( 'incompatible', 'schema_unready', 'migration_pending', 'degraded', 'reference_lookup_failed' ),
		);
		if ( ! self::exact_keys( $response, $expected ) || ! is_int( $response['contract_version'] ) || self::CONTRACT_VERSION !== $response['contract_version'] || ! self::decision_reason_valid( $response, $pairs ) ) {
			return self::deletion_result( 'unavailable', 'reference_lookup_failed', array(), array(), 'none' );
		}
		foreach ( array( 'library_version_ids', 'library_item_ids', 'working_media_source_ids', 'working_media_track_ids', 'published_revision_ids', 'published_course_ids' ) as $field ) {
			if ( ! self::valid_id_list( $response[ $field ] ) ) {
				return self::deletion_result( 'unavailable', 'reference_lookup_failed', array(), array(), 'none' );
			}
		}
		if ( ! self::subset( $response['library_version_ids'], $versions ) || ! self::subset( $response['library_item_ids'], $items ) ) {
			return self::deletion_result( 'unavailable', 'reference_lookup_failed', array(), array(), 'none' );
		}
		if ( in_array( $response['decision'], array( 'allow', 'unavailable' ), true ) && self::response_has_reference_ids( $response ) ) {
			return self::deletion_result( 'unavailable', 'reference_lookup_failed', array(), array(), 'none' );
		}
		// Working document options may pin only a requested Library item/version.
		if ( 'blocked' === $response['decision'] && ! $response['working_media_source_ids'] && ! $response['published_revision_ids'] && ! $response['library_item_ids'] && ! $response['library_version_ids'] ) {
			return self::deletion_result( 'unavailable', 'reference_lookup_failed', array(), array(), 'none' );
		}
		return array_merge( $response, array( 'source' => $source ) );
	}

	/**
	 * Validate a recoverable-claim response against the submitted claim.
	 *
	 * @param mixed               $response Untrusted recoverable-claim response.
	 * @param array<string,mixed> $claim Normalized claim identity expected in the response.
	 * @param mixed               $source Authority source label.
	 * @return array<string,mixed>
	 */
	private static function normalize_claim_response( $response, array $claim, $source ) {
		$expected = array( 'decision', 'reason', 'contract_version', 'course_id', 'entity_id', 'entity_type' );
		$pairs    = array(
			'valid'       => array( 'claim_linked' ),
			'invalid'     => array( 'invalid_claim', 'claim_unlinked' ),
			'unavailable' => array( 'incompatible', 'schema_unready', 'migration_pending', 'degraded', 'claim_lookup_failed' ),
		);
		if ( ! self::exact_keys( $response, $expected ) || ! is_int( $response['contract_version'] ) || self::CONTRACT_VERSION !== $response['contract_version'] || ! self::decision_reason_valid( $response, $pairs ) || ! self::same_claim( $response, $claim ) ) {
			return self::claim_result( 'unavailable', 'claim_lookup_failed', $claim, 'none' );
		}
		return self::claim_result( $response['decision'], $response['reason'], $claim, $source );
	}

	/**
	 * Validate the gateway decision for the requested global operation.
	 *
	 * @param mixed $response Untrusted global-operation authority response.
	 * @param mixed $action Requested authoring operation.
	 * @param mixed $source Authority source label.
	 * @return array<string,mixed>
	 */
	private static function normalize_operation_response( $response, $action, $source ) {
		$expected = array( 'decision', 'reason', 'action', 'contract_version' );
		$pairs    = array(
			'allow'       => array( 'legacy_global_lms_authoring' ),
			'deny'        => array( 'invalid_operation', 'policy_denied' ),
			'unavailable' => array( 'incompatible', 'schema_unready', 'migration_pending', 'degraded', 'authorization_failed' ),
		);
		if ( ! self::exact_keys( $response, $expected ) || ! is_int( $response['contract_version'] ) || self::CONTRACT_VERSION !== $response['contract_version'] || ! self::decision_reason_valid( $response, $pairs ) || ! is_string( $response['action'] ) || $response['action'] !== $action ) {
			return self::operation_result( 'unavailable', 'authorization_failed', $action, 'none' );
		}
		return self::operation_result( $response['decision'], $response['reason'], $action, $source );
	}

	/**
	 * Compare required media identity fields with their expected native types.
	 *
	 * @param array<string,mixed> $response Gateway response with the required field set.
	 * @param array<string,mixed> $identity Normalized media identity to compare.
	 * @return bool
	 */
	private static function same_media_identity( array $response, array $identity ) {
		foreach ( array( 'course_id', 'entity_id', 'expected_revision' ) as $field ) {
			if ( ! is_int( $response[ $field ] ) || $response[ $field ] !== $identity[ $field ] ) {
				return false;
			}
		}
		foreach ( array( 'entity_type', 'role', 'language_code', 'timeline_group' ) as $field ) {
			if ( ! is_string( $response[ $field ] ) || $response[ $field ] !== $identity[ $field ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Compare the response course and typed entity with the submitted claim.
	 *
	 * @param array<string,mixed> $response Gateway response with the required claim fields.
	 * @param array<string,mixed> $claim Normalized claim identity to compare.
	 * @return bool
	 */
	private static function same_claim( array $response, array $claim ) {
		return is_int( $response['course_id'] ) && is_int( $response['entity_id'] ) && is_string( $response['entity_type'] ) && $response['course_id'] === $claim['course_id'] && $response['entity_id'] === $claim['entity_id'] && $response['entity_type'] === $claim['entity_type'];
	}

	/**
	 * Normalize the media binding and record whether its required fields are valid.
	 *
	 * @param mixed $course_id Course identifier candidate.
	 * @param mixed $entity_type Course, syllabus or attachment kind candidate.
	 * @param mixed $entity_id Typed-entity identifier candidate.
	 * @param mixed $role Media role candidate.
	 * @param mixed $language Media language candidate.
	 * @param mixed $timeline Timeline group candidate.
	 * @param mixed $revision Expected course revision candidate.
	 * @return array<string,mixed>
	 */
	private static function media_identity( $course_id, $entity_type, $entity_id, $role, $language, $timeline, $revision ) {
		$identity          = array(
			'course_id'         => self::media_positive_id( $course_id ),
			'entity_type'       => self::normalize_key( $entity_type ),
			'entity_id'         => self::media_positive_id( $entity_id ),
			'role'              => self::normalize_key( $role ),
			'language_code'     => self::language( $language ),
			'timeline_group'    => self::normalize_key( $timeline ),
			'expected_revision' => self::media_positive_id( $revision ),
		);
		$identity['valid'] = $identity['course_id'] > 0 && $identity['entity_id'] > 0 && $identity['expected_revision'] > 0 && in_array( $identity['entity_type'], array( 'course', 'syllabus', 'attachment' ), true ) && in_array( $identity['role'], array( 'main', 'dub', 'subtitle', 'transcript' ), true ) && '' !== $identity['language_code'] && '' !== $identity['timeline_group'];
		return $identity;
	}

	/**
	 * Normalize a media identity identifier without allowing integer overflow
	 * to collapse into PHP_INT_MAX and accidentally identify a real resource.
	 *
	 * @param mixed $value Identifier candidate checked against the native integer range.
	 * @return int
	 */
	private static function media_positive_id( $value ) {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]*$/', $value ) ) {
			return 0;
		}
		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
			return 0;
		}
		return (int) $value;
	}

	/**
	 * Resolve an omitted media principal and normalize its identifier.
	 *
	 * @param mixed $value Explicit WordPress principal, or null for the current principal.
	 * @return int
	 */
	private static function media_user_id( $value ) {
		if ( null === $value && function_exists( 'get_current_user_id' ) ) {
			$value = get_current_user_id();
		}
		return self::media_positive_id( $value );
	}

	/**
	 * Build the finite media decision with its normalized request identity.
	 *
	 * @param mixed               $decision Operation decision label.
	 * @param mixed               $reason Operation-specific reason label.
	 * @param array<string,mixed> $identity Normalized media binding retained in the result.
	 * @param mixed               $source_version_id Gateway source version identifier.
	 * @param mixed               $current_revision Gateway current course revision.
	 * @param mixed               $source Authority source label.
	 * @return array<string,mixed>
	 */
	private static function media_result( $decision, $reason, array $identity, $source_version_id, $current_revision, $source ) {
		return array(
			'decision'          => (string) $decision,
			'reason'            => (string) $reason,
			'source_version_id' => (int) $source_version_id,
			'current_revision'  => (int) $current_revision,
			'contract_version'  => self::CONTRACT_VERSION,
			'course_id'         => (int) $identity['course_id'],
			'entity_type'       => (string) $identity['entity_type'],
			'entity_id'         => (int) $identity['entity_id'],
			'role'              => (string) $identity['role'],
			'language_code'     => (string) $identity['language_code'],
			'timeline_group'    => (string) $identity['timeline_group'],
			'expected_revision' => (int) $identity['expected_revision'],
			'source'            => (string) $source,
		);
	}

	/**
	 * Build the finite decision for a Library working-media version.
	 *
	 * @param mixed $decision Operation decision label.
	 * @param mixed $reason Operation-specific reason label.
	 * @param mixed $course_id Course identifier retained in the result.
	 * @param mixed $version_id Library version identifier retained in the result.
	 * @param mixed $source Authority source label.
	 * @return array<string,mixed>
	 */
	private static function working_result( $decision, $reason, $course_id, $version_id, $source ) {
		return array(
			'decision'           => (string) $decision,
			'reason'             => (string) $reason,
			'course_id'          => (int) $course_id,
			'library_version_id' => (int) $version_id,
			'contract_version'   => self::CONTRACT_VERSION,
			'source'             => (string) $source,
		);
	}

	/**
	 * Build the finite deletion decision from grouped LMS references.
	 *
	 * @param mixed               $decision Operation decision label.
	 * @param mixed               $reason Operation-specific reason label.
	 * @param array<string,mixed> $working Working references grouped by version, source and track.
	 * @param array<string,mixed> $published Published references grouped by entity kind.
	 * @param mixed               $source Authority source label.
	 * @return array<string,mixed>
	 */
	private static function deletion_result( $decision, $reason, array $working, array $published, $source ) {
		return array(
			'decision'                 => (string) $decision,
			'reason'                   => (string) $reason,
			'library_version_ids'      => self::id_list( array_merge( (array) ( $working['version'] ?? array() ), (array) ( $published['version'] ?? array() ) ) ),
			'library_item_ids'         => self::id_list( $published['item'] ?? array() ),
			'working_media_source_ids' => self::id_list( $working['source'] ?? array() ),
			'working_media_track_ids'  => self::id_list( $working['track'] ?? array() ),
			'published_revision_ids'   => self::id_list( $published['revision'] ?? array() ),
			'published_course_ids'     => self::id_list( $published['course'] ?? array() ),
			'contract_version'         => self::CONTRACT_VERSION,
			'source'                   => (string) $source,
		);
	}

	/**
	 * Build the finite claim decision with its normalized entity identity.
	 *
	 * @param mixed               $decision Claim decision label.
	 * @param mixed               $reason Claim-specific reason label.
	 * @param array<string,mixed> $claim Normalized course and typed-entity claim.
	 * @param mixed               $source Authority source label.
	 * @return array<string,mixed>
	 */
	private static function claim_result( $decision, $reason, array $claim, $source ) {
		return array(
			'decision'         => (string) $decision,
			'reason'           => (string) $reason,
			'contract_version' => self::CONTRACT_VERSION,
			'course_id'        => (int) $claim['course_id'],
			'entity_id'        => (int) $claim['entity_id'],
			'entity_type'      => (string) $claim['entity_type'],
			'source'           => (string) $source,
		);
	}

	/**
	 * Build the finite decision for a global authoring operation.
	 *
	 * @param mixed $decision Operation decision label.
	 * @param mixed $reason Operation-specific reason label.
	 * @param mixed $action Requested global authoring operation.
	 * @param mixed $source Authority source label.
	 * @return array<string,mixed>
	 */
	private static function operation_result( $decision, $reason, $action, $source ) {
		return array(
			'decision'         => (string) $decision,
			'reason'           => (string) $reason,
			'action'           => (string) $action,
			'contract_version' => self::CONTRACT_VERSION,
			'source'           => (string) $source,
		);
	}

	/**
	 * Resolve an optional integration symbol without making it a discovered
	 * compile-time dependency of the neutral Library runtime.
	 *
	 * @param string $class Optional integration class name.
	 * @return class-string
	 */
	private static function optional_class_name( string $class ): string {
		return trim( $class );
	}

	/**
	 * List the optional host classes used as integration markers.
	 *
	 * @return array<int,class-string>
	 */
	private static function network_marker_classes(): array {
		return array(
			self::optional_class_name( 'IARF_LMS_DB_Installer' ),
			self::optional_class_name( 'IARF_LMS_Access_Policy' ),
			self::optional_class_name( 'IARF_LMS_Localization_Service' ),
			self::optional_class_name( 'IARF_LMS_Publication_Service' ),
			self::optional_class_name( 'IARF_LMS_Library_Gateway' ),
		);
	}

	/**
	 * Check the peer method visibility, static declaration and fixed arity.
	 *
	 * @param string $class Peer class name.
	 * @param string $method Peer method name.
	 * @param int    $arity Expected total parameter count.
	 * @return bool
	 */
	private static function public_static_method( $class, $method, $arity ) {
		try {
			if ( ! class_exists( $class ) || ! method_exists( $class, $method ) ) {
				return false;
			}
			$reflection = new ReflectionMethod( $class, $method );
			return $reflection->isPublic()
				&& $reflection->isStatic()
				&& ! $reflection->isVariadic()
				&& $reflection->getNumberOfParameters() === $arity
				&& $reflection->getNumberOfRequiredParameters() <= $arity;
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Distinguish an absent optional peer method from a malformed declaration.
	 *
	 * @param string $gateway_class Gateway class name.
	 * @param string $method Optional operation name.
	 * @param int    $arity Expected parameter count.
	 * @return 'absent'|'callable'|'malformed'
	 */
	private static function optional_gateway_method_state( $gateway_class, $method, $arity ) {
		try {
			$reflection = new ReflectionClass( $gateway_class );
			if ( ! $reflection->hasMethod( $method ) ) {
				return 'absent';
			}
			return self::public_static_method( $gateway_class, $method, $arity ) ? 'callable' : 'malformed';
		} catch ( Throwable $error ) {
			return 'malformed';
		}
	}

	/**
	 * Invoke only the validated optional peer operation.
	 *
	 * @param string           $gateway_class Gateway class name.
	 * @param string           $method Optional operation name.
	 * @param array<int,mixed> $arguments Positional arguments.
	 * @return mixed
	 */
	private static function invoke_optional_gateway_method( $gateway_class, $method, array $arguments ) {
		return ( new ReflectionMethod( $gateway_class, $method ) )->invokeArgs( null, $arguments );
	}

	/**
	 * Compare the complete response key set with the expected field names.
	 *
	 * @param mixed             $value Response value whose field set must be checked.
	 * @param array<int,string> $keys Complete expected field names.
	 * @return bool
	 */
	private static function exact_keys( $value, array $keys ) {
		if ( ! is_array( $value ) ) {
			return false;
		}
		$actual = array_keys( $value );
		sort( $actual );
		$expected = $keys;
		sort( $expected );
		return $actual === $expected;
	}

	/**
	 * Validate a native decision and reason against the operation-specific pairs.
	 *
	 * @param mixed                           $response Response containing the decision and reason.
	 * @param array<string,array<int,string>> $pairs Allowed reason labels keyed by decision.
	 * @return bool
	 */
	private static function decision_reason_valid( $response, array $pairs ) {
		return is_array( $response )
			&& isset( $response['decision'], $response['reason'] )
			&& is_string( $response['decision'] )
			&& is_string( $response['reason'] )
			&& isset( $pairs[ $response['decision'] ] )
			&& in_array( $response['reason'], $pairs[ $response['decision'] ], true );
	}

	/**
	 * Check whether any protected-reference identifier list is nonempty.
	 *
	 * @param array<string,mixed> $response Reference response with validated identifier lists.
	 * @return bool
	 */
	private static function response_has_reference_ids( array $response ) {
		foreach ( array( 'library_version_ids', 'library_item_ids', 'working_media_source_ids', 'working_media_track_ids', 'published_revision_ids', 'published_course_ids' ) as $field ) {
			if ( ! empty( $response[ $field ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Require an already normalized list of positive unique identifiers.
	 *
	 * @param mixed $value Identifier list candidate.
	 * @return bool
	 */
	private static function valid_id_list( $value ) {
		return is_array( $value ) && self::id_list( $value ) === $value && ! in_array( 0, $value, true );
	}

	/**
	 * Check that every response identifier belongs to the requested set.
	 *
	 * @param array<int,int> $values Identifiers returned by the gateway.
	 * @param array<int,int> $requested Identifiers requested from the gateway.
	 * @return bool
	 */
	private static function subset( array $values, array $requested ) {
		return ! array_diff( $values, $requested );
	}

	/**
	 * Normalize, sort and deduplicate the supplied identifiers.
	 *
	 * @param mixed $ids Identifier candidates to normalize.
	 * @return array<int,int>
	 */
	private static function id_list( $ids ) {
		$result = array();
		foreach ( (array) $ids as $id ) {
			$normalized = self::positive_id( $id );
			if ( $normalized > 0 ) {
				$result[] = $normalized;
			}
		}
		sort( $result, SORT_NUMERIC );
		return array_values( array_unique( $result ) );
	}

	/**
	 * Normalize an identifier using the existing integer and decimal-string rules.
	 *
	 * @param mixed $value Identifier candidate.
	 * @return int
	 */
	private static function positive_id( $value ) {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( is_string( $value ) && preg_match( '/^[1-9][0-9]*$/', $value ) ) {
			return (int) $value;
		}
		return 0;
	}

	/**
	 * Test for a native nonnegative integer.
	 *
	 * @param mixed $value Value to check for a native nonnegative integer.
	 * @return bool
	 */
	private static function nonnegative_int( $value ) {
		return is_int( $value ) && $value >= 0;
	}

	/**
	 * Resolve the current principal when omitted and normalize its identifier.
	 *
	 * @param mixed $value Explicit principal, or null for the current principal.
	 * @return int
	 */
	private static function user_id( $value ) {
		if ( null === $value && function_exists( 'get_current_user_id' ) ) {
			try {
				$value = get_current_user_id();
			} catch ( Throwable $error ) {
				return 0; }
		}
		return self::positive_id( $value );
	}

	/**
	 * Normalize scalar keys to the accepted lowercase identifier characters.
	 *
	 * @param mixed $value Scalar key candidate.
	 * @return string
	 */
	private static function normalize_key( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = strtolower( trim( (string) $value ) );
		return '' !== $value && preg_match( '/^[a-z0-9_-]+$/', $value ) ? $value : '';
	}

	/**
	 * Normalize language aliases and bounded tag components.
	 *
	 * @param mixed $value Language name or tag candidate.
	 * @return string
	 */
	private static function language( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value   = trim( str_replace( '_', '-', (string) $value ) );
		$aliases = array(
			'en'        => 'en',
			'english'   => 'en',
			'du'        => 'nl',
			'dutch'     => 'nl',
			'ge'        => 'de',
			'german'    => 'de',
			'hu'        => 'hu',
			'hungarian' => 'hu',
		);
		$key     = strtolower( $value );
		if ( isset( $aliases[ $key ] ) ) {
			$value = $aliases[ $key ];
		}
		if ( '' === $value ) {
			return '';
		}
		$parts = explode( '-', $value );
		if ( ! preg_match( '/^[A-Za-z]{2,8}$/', $parts[0] ) ) {
			return '';
		}
		$parts[0] = strtolower( $parts[0] );
		foreach ( $parts as $index => $part ) {
			if ( 0 === $index ) {
				continue;
			}
			if ( ! preg_match( '/^[A-Za-z0-9]{1,8}$/', $part ) ) {
				return '';
			}
			if ( 4 === strlen( $part ) && ctype_alpha( $part ) ) {
				$parts[ $index ] = ucfirst( strtolower( $part ) );
			} elseif ( ( 2 === strlen( $part ) && ctype_alpha( $part ) ) || ( 3 === strlen( $part ) && ctype_digit( $part ) ) ) {
				$parts[ $index ] = strtoupper( $part );
			} else {
				$parts[ $index ] = strtolower( $part );
			}
		}
		$normalized = implode( '-', $parts );
		return strlen( $normalized ) <= 35 ? $normalized : '';
	}
}
