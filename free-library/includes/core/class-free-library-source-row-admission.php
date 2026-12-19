<?php
/**
 * Shared row-admission readers for protected source-scan evidence.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Analysis_Evidence_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-analysis-evidence-contract.php';
}

if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

if ( ! class_exists( 'Free_Library_Source_Cursor_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-cursor-contract.php';
}

/**
 * Admits stored source-session, object, entry, analysis and candidate rows.
 *
 * The readers are pure: locking and SQL remain local to each store or journal.
 */
final class Free_Library_Source_Row_Admission {

	/**
	 * Maximum canonical count admitted from native database values.
	 */
	const MAX_COUNT = 9007199254740991;

	/**
	 * Bind a stored duplicate-candidate disposition kind.
	 */
	const DUPLICATE_BASIS_KIND = 'blinded_content_v1';

	/**
	 * Admit a bounded canonical nonnegative native count.
	 *
	 * @param mixed $value Raw value.
	 * @return int|null
	 */
	public static function count_db( $value ): ?int {
		return is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT ? $value : ( is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && strlen( $value ) < 17 && (int) $value <= self::MAX_COUNT ? (int) $value : null );
	}

	/**
	 * Admit a bounded canonical positive native identity.
	 *
	 * @param mixed $value Raw value.
	 * @return int|null
	 */
	public static function positive_db( $value ): ?int {
		$value = self::count_db( $value );
		return null !== $value && $value > 0 ? $value : null;
	}

	/**
	 * Retain an absent count or admit its canonical nonnegative value.
	 *
	 * @param mixed $value Raw value.
	 * @return int|null
	 */
	public static function nullable_count( $value ): ?int {
		return null === $value ? null : self::count_db( $value );
	}

	/**
	 * Require an exact UTC SQL datetime without parser warnings or repair.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Accept absence or a valid bounded nonnegative count.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function valid_nullable_count( $value ): bool {
		return null === $value || null !== self::count_db( $value );
	}

	/**
	 * Validate the present text value against a byte bound, allowing absence.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max Maximum bytes.
	 * @return bool
	 */
	public static function valid_nullable_text( $value, int $max ): bool {
		return null === $value || ( is_string( $value ) && strlen( $value ) <= $max );
	}

	/**
	 * Accept absence or a canonical evidence fingerprint.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function valid_nullable_fingerprint( $value ): bool {
		return null === $value || Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $value );
	}

	/**
	 * Accept absence or the bounded canonical algorithm identifier.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function valid_nullable_algorithm( $value ): bool {
		return null === $value || ( is_string( $value ) && 1 === preg_match( '/^[a-z0-9][a-z0-9._-]{0,31}$/D', $value ) );
	}

	/**
	 * Accept absence or an exact UTC SQL timestamp.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function valid_nullable_timestamp( $value ): bool {
		return null === $value || self::valid_timestamp( $value );
	}

	/**
	 * Compare key sets independently of their input order.
	 *
	 * @param array<mixed>      $value Raw value.
	 * @param array<int,string> $expected Expected keys.
	 * @return bool
	 */
	public static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/**
	 * Admit one stored scan-entry row.
	 *
	 * @param mixed $row Raw row, null for absence, false for failure.
	 * @param bool  $with_created_at Whether to include created_at in the result.
	 * @return array<string,mixed>|null|false
	 */
	public static function normalize_scan_entry( $row, bool $with_created_at = true ) {
		if ( null === $row || false === $row ) {
			return $row;
		}
		$keys = array( 'id', 'scan_id', 'entry_fingerprint', 'source_object_id', 'source_object_observation_revision', 'entry_state', 'evidence_fingerprint', 'reason_code', 'created_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys || null === self::positive_db( $row['id'] ) || null === self::positive_db( $row['scan_id'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['entry_fingerprint'] ) || ( null !== $row['source_object_id'] && null === self::positive_db( $row['source_object_id'] ) ) || ( null !== $row['source_object_observation_revision'] && null === self::positive_db( $row['source_object_observation_revision'] ) ) || ! in_array( $row['entry_state'], array( 'observed', 'finding' ), true ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['evidence_fingerprint'] ) || ( null !== $row['reason_code'] && ( ! is_string( $row['reason_code'] ) || strlen( $row['reason_code'] ) > 64 ) ) || ! self::valid_timestamp( $row['created_at'] ) ) {
			return false;
		}
		$out = array(
			'id'                                 => (int) self::positive_db( $row['id'] ),
			'scan_id'                            => (int) self::positive_db( $row['scan_id'] ),
			'entry_fingerprint'                  => $row['entry_fingerprint'],
			'source_object_id'                   => null === $row['source_object_id'] ? null : (int) self::positive_db( $row['source_object_id'] ),
			'source_object_observation_revision' => null === $row['source_object_observation_revision'] ? null : (int) self::positive_db( $row['source_object_observation_revision'] ),
			'entry_state'                        => $row['entry_state'],
			'evidence_fingerprint'               => $row['evidence_fingerprint'],
			'reason_code'                        => $row['reason_code'],
		);
		if ( $with_created_at ) {
			$out['created_at'] = $row['created_at'];
		}
		return $out;
	}

	/**
	 * Admit one stored analysis row.
	 *
	 * @param mixed $row Raw row, null for absence, false for failure.
	 * @return array<string,mixed>|null|false
	 */
	public static function normalize_analysis( $row ) {
		if ( null === $row || false === $row ) {
			return $row;
		}
		$keys = array( 'id', 'analysis_uuid', 'scan_id', 'scan_entry_id', 'source_object_id', 'source_object_observation_revision', 'source_configuration_generation', 'entry_fingerprint', 'entry_evidence_fingerprint', 'analysis_contract_version', 'analysis_policy_fingerprint', 'analysis_state', 'reason_code', 'detected_media_type', 'classifier_kind', 'classifier_version', 'sniffed_bytes', 'hashed_bytes', 'metadata_status', 'content_fingerprint_kind', 'content_fingerprint_key_version', 'content_fingerprint', 'evidence_fingerprint', 'created_by', 'created_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys || null === self::positive_db( $row['id'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $row['analysis_uuid'] ) || null === self::positive_db( $row['scan_id'] ) || null === self::positive_db( $row['scan_entry_id'] ) || null === self::positive_db( $row['source_object_id'] ) || null === self::positive_db( $row['source_object_observation_revision'] ) || null === self::positive_db( $row['source_configuration_generation'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['entry_fingerprint'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['entry_evidence_fingerprint'] ) || 1 !== self::positive_db( $row['analysis_contract_version'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['analysis_policy_fingerprint'] ) || ! is_string( $row['analysis_state'] ) || ! is_string( $row['reason_code'] ) || ! is_string( $row['detected_media_type'] ) || ! is_string( $row['classifier_kind'] ) || 1 !== self::positive_db( $row['classifier_version'] ) || null === self::count_db( $row['sniffed_bytes'] ) || null === self::count_db( $row['hashed_bytes'] ) || ! is_string( $row['metadata_status'] ) || ( null !== $row['content_fingerprint_key_version'] && null === self::positive_db( $row['content_fingerprint_key_version'] ) ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['evidence_fingerprint'] ) || null === self::positive_db( $row['created_by'] ) || ! self::valid_timestamp( $row['created_at'] ) ) {
			return false;
		}
		$analysis = array(
			'analysis_state'                  => $row['analysis_state'],
			'reason_code'                     => $row['reason_code'],
			'detected_media_type'             => $row['detected_media_type'],
			'classifier_kind'                 => $row['classifier_kind'],
			'classifier_version'              => 1,
			'sniffed_bytes'                   => self::count_db( $row['sniffed_bytes'] ),
			'hashed_bytes'                    => self::count_db( $row['hashed_bytes'] ),
			'metadata_status'                 => $row['metadata_status'],
			'content_fingerprint_kind'        => $row['content_fingerprint_kind'],
			'content_fingerprint_key_version' => null === $row['content_fingerprint_key_version'] ? null : self::positive_db( $row['content_fingerprint_key_version'] ),
			'content_fingerprint'             => $row['content_fingerprint'],
		);
		if ( null === Free_Library_Source_Analysis_Evidence_Contract::validate_analysis( $analysis ) ) {
			return false;
		}
		return array(
			'id'                                 => (int) self::positive_db( $row['id'] ),
			'analysis_uuid'                      => $row['analysis_uuid'],
			'scan_id'                            => (int) self::positive_db( $row['scan_id'] ),
			'scan_entry_id'                      => (int) self::positive_db( $row['scan_entry_id'] ),
			'source_object_id'                   => (int) self::positive_db( $row['source_object_id'] ),
			'source_object_observation_revision' => (int) self::positive_db( $row['source_object_observation_revision'] ),
			'source_configuration_generation'    => (int) self::positive_db( $row['source_configuration_generation'] ),
			'entry_fingerprint'                  => $row['entry_fingerprint'],
			'entry_evidence_fingerprint'         => $row['entry_evidence_fingerprint'],
			'analysis_contract_version'          => 1,
			'analysis_policy_fingerprint'        => $row['analysis_policy_fingerprint'],
			'analysis_state'                     => $analysis['analysis_state'],
			'reason_code'                        => $analysis['reason_code'],
			'detected_media_type'                => $analysis['detected_media_type'],
			'classifier_kind'                    => $analysis['classifier_kind'],
			'classifier_version'                 => $analysis['classifier_version'],
			'sniffed_bytes'                      => $analysis['sniffed_bytes'],
			'hashed_bytes'                       => $analysis['hashed_bytes'],
			'metadata_status'                    => $analysis['metadata_status'],
			'content_fingerprint_kind'           => $analysis['content_fingerprint_kind'],
			'content_fingerprint_key_version'    => $analysis['content_fingerprint_key_version'],
			'content_fingerprint'                => $analysis['content_fingerprint'],
			'evidence_fingerprint'               => $row['evidence_fingerprint'],
			'created_by'                         => (int) self::positive_db( $row['created_by'] ),
			'created_at'                         => $row['created_at'],
		);
	}

	/**
	 * Admit one stored duplicate-candidate row.
	 *
	 * @param mixed             $row Raw row, null for absence, false for failure.
	 * @param int|null          $scan_id Expected scan identity, or null when unconstrained.
	 * @param array<int,int>|null $selected Selected analysis identities that a candidate must involve.
	 * @return array<string,mixed>|null|false
	 */
	public static function normalize_candidate( $row, ?int $scan_id = null, ?array $selected = null ) {
		if ( null === $row || false === $row ) {
			return $row;
		}
		$keys = array( 'id', 'candidate_uuid', 'scan_id', 'left_analysis_id', 'right_analysis_id', 'basis_kind', 'basis_fingerprint', 'evidence_fingerprint', 'created_by', 'created_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys ) {
			return false;
		}
		$id    = self::positive_db( $row['id'] );
		$scan  = self::positive_db( $row['scan_id'] );
		$left  = self::positive_db( $row['left_analysis_id'] );
		$right = self::positive_db( $row['right_analysis_id'] );
		if ( null === $id || ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $row['candidate_uuid'] ) || null === $scan || ( null !== $scan_id && $scan !== $scan_id ) || null === $left || null === $right || $left >= $right || self::DUPLICATE_BASIS_KIND !== $row['basis_kind'] || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['basis_fingerprint'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['evidence_fingerprint'] ) || null === self::positive_db( $row['created_by'] ) || ! self::valid_timestamp( $row['created_at'] ) || ( null !== $selected && ! in_array( $left, $selected, true ) && ! in_array( $right, $selected, true ) ) ) {
			return false;
		}
		return array(
			'id'                   => (int) $id,
			'candidate_uuid'       => $row['candidate_uuid'],
			'scan_id'              => (int) $scan,
			'left_analysis_id'     => (int) $left,
			'right_analysis_id'    => (int) $right,
			'basis_kind'           => $row['basis_kind'],
			'basis_fingerprint'    => $row['basis_fingerprint'],
			'evidence_fingerprint' => $row['evidence_fingerprint'],
			'created_by'           => (int) self::positive_db( $row['created_by'] ),
			'created_at'           => $row['created_at'],
		);
	}

	/**
	 * Admit one stored source-object observation and derive its evidence.
	 *
	 * @param mixed $row Raw row, null for absence, false for failure.
	 * @param array<string,mixed> $source Validated source identity and generation.
	 * @param int|null $expected_id Expected object identity, or null when unconstrained.
	 * @param bool $allow_unavailable Whether an unavailable observation state is admitted.
	 * @return array<string,mixed>|null|false
	 */
	public static function normalize_scan_object( $row, array $source, ?int $expected_id = null, bool $allow_unavailable = false ) {
		if ( null === $row || false === $row ) {
			return $row;
		}
		$keys = array( 'id', 'object_uuid', 'source_id', 'source_configuration_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision', 'observation_state', 'display_name', 'media_type', 'size_bytes', 'modified_at', 'etag_fingerprint', 'checksum_algorithm', 'checksum_fingerprint', 'first_observed_at', 'last_observed_at', 'created_at', 'updated_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys ) {
			return false;
		}
		$valid_states = $allow_unavailable ? array( 'available', 'unavailable' ) : array( 'available' );
		$id           = self::positive_db( $row['id'] );
		$generation   = self::positive_db( $row['source_configuration_generation'] );
		$revision     = self::positive_db( $row['observation_revision'] );
		if ( null === $id || ( null !== $expected_id && $id !== $expected_id ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $row['object_uuid'] ) || self::positive_db( $row['source_id'] ) !== (int) $source['id'] || null === $generation || 'source_locator' !== $row['identity_kind'] || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['identity_fingerprint'] ) || ! Free_Library_Local_Mount_Allowlist::valid_locator( $row['locator_ref'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['locator_fingerprint'] ) || null === $revision || ! in_array( $row['observation_state'], $valid_states, true ) || ! is_string( $row['display_name'] ) || strlen( $row['display_name'] ) > 255 || ! self::valid_nullable_text( $row['media_type'], 191 ) || ! self::valid_nullable_count( $row['size_bytes'] ) || ! self::valid_nullable_timestamp( $row['modified_at'] ) || ! self::valid_nullable_fingerprint( $row['etag_fingerprint'] ) || ! self::valid_nullable_algorithm( $row['checksum_algorithm'] ) || ! self::valid_nullable_fingerprint( $row['checksum_fingerprint'] ) || ( ( null === $row['checksum_algorithm'] ) !== ( null === $row['checksum_fingerprint'] ) ) || ! self::valid_timestamp( $row['first_observed_at'] ) || ! self::valid_timestamp( $row['last_observed_at'] ) || ! self::valid_timestamp( $row['created_at'] ) || ! self::valid_timestamp( $row['updated_at'] ) ) {
			return false;
		}
		$parts    = explode( '/', $row['locator_ref'] );
		$display  = end( $parts );
		$identity = Free_Library_Source_Canonical_JSON::encode(
			array(
				'identity_kind'  => 'source_locator',
				'locator_ref'    => $row['locator_ref'],
				'schema_version' => 1,
				'source_id'      => $source['source_uuid'],
			)
		);
		$evidence = Free_Library_Source_Canonical_JSON::encode(
			array(
				'source_uuid'                     => $source['source_uuid'],
				'source_configuration_generation' => $generation,
				'identity_kind'                   => 'source_locator',
				'identity_fingerprint'            => $identity['fingerprint'] ?? null,
				'source_locator'                  => $row['locator_ref'],
				'locator_fingerprint'             => $row['locator_fingerprint'],
				'availability'                    => 'available',
				'display_name'                    => $row['display_name'],
				'media_type'                      => $row['media_type'],
				'size_bytes'                      => null === $row['size_bytes'] ? null : self::count_db( $row['size_bytes'] ),
				'modified_at'                     => $row['modified_at'],
				'etag_fingerprint'                => $row['etag_fingerprint'],
				'checksum_algorithm'              => $row['checksum_algorithm'],
				'checksum_fingerprint'            => $row['checksum_fingerprint'],
			)
		);
		if ( 'accepted' !== ( $identity['state'] ?? null ) || 'accepted' !== ( $evidence['state'] ?? null ) || $display !== $row['display_name'] || ! hash_equals( hash( 'sha256', $row['locator_ref'] ), $row['locator_fingerprint'] ) || ! hash_equals( (string) $identity['fingerprint'], $row['identity_fingerprint'] ) ) {
			return false;
		}
		return array(
			'id'                              => (int) $id,
			'object_uuid'                     => $row['object_uuid'],
			'source_id'                       => (int) self::positive_db( $row['source_id'] ),
			'source_configuration_generation' => (int) $generation,
			'identity_kind'                   => 'source_locator',
			'identity_fingerprint'            => $row['identity_fingerprint'],
			'locator_ref'                     => $row['locator_ref'],
			'locator_fingerprint'             => $row['locator_fingerprint'],
			'observation_revision'            => (int) $revision,
			'observation_state'               => $row['observation_state'],
			'display_name'                    => $row['display_name'],
			'media_type'                      => $row['media_type'],
			'size_bytes'                      => null === $row['size_bytes'] ? null : self::count_db( $row['size_bytes'] ),
			'modified_at'                     => $row['modified_at'],
			'etag_fingerprint'                => $row['etag_fingerprint'],
			'checksum_algorithm'              => $row['checksum_algorithm'],
			'checksum_fingerprint'            => $row['checksum_fingerprint'],
			'first_observed_at'               => $row['first_observed_at'],
			'last_observed_at'                => $row['last_observed_at'],
			'created_at'                      => $row['created_at'],
			'updated_at'                      => $row['updated_at'],
			'evidence_fingerprint'            => $evidence['fingerprint'],
		);
	}

	/**
	 * Admit one compact reviewed-journal scan-session row.
	 *
	 * @param mixed       $row Raw row, null for absence, false for failure.
	 * @param string|null $expected_scan_ref Exact scan reference when supplied.
	 * @return array<string,mixed>|null|false
	 */
	public static function normalize_review_session( $row, ?string $expected_scan_ref = null ) {
		if ( null === $row || false === $row ) {
			return $row;
		}
		$keys     = array( 'id', 'scan_ref', 'scan_fingerprint', 'source_id', 'source_configuration_generation', 'traversal_contract_version', 'traversal_policy_fingerprint', 'lifecycle_state', 'revision', 'cursor_state', 'cursor_fingerprint', 'examined_count', 'observed_count', 'finding_count', 'created_by', 'updated_by', 'created_at', 'updated_at', 'completed_at' );
		$scan_ref = null === $expected_scan_ref ? ( is_string( $row['scan_ref'] ?? null ) ? $row['scan_ref'] : '' ) : $expected_scan_ref;
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys || $row['scan_ref'] !== $scan_ref || ! Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $row['scan_ref'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['scan_fingerprint'] ) || ! hash_equals( hash( 'sha256', $scan_ref ), $row['scan_fingerprint'] ) ) {
			return false;
		}
		$id         = self::positive_db( $row['id'] );
		$source_id  = self::positive_db( $row['source_id'] );
		$generation = self::positive_db( $row['source_configuration_generation'] );
		$version    = self::positive_db( $row['traversal_contract_version'] );
		$revision   = self::positive_db( $row['revision'] );
		$examined   = self::count_db( $row['examined_count'] );
		$observed   = self::count_db( $row['observed_count'] );
		$findings   = self::count_db( $row['finding_count'] );
		$created_by = self::positive_db( $row['created_by'] );
		$updated_by = self::positive_db( $row['updated_by'] );
		$completed  = 'completed' === $row['lifecycle_state'];
		if ( null === $id || null === $source_id || null === $generation || ! in_array( $version, array( 1, 2, 3 ), true ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['traversal_policy_fingerprint'] ) || null === $revision || ! is_string( $row['cursor_state'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['cursor_fingerprint'] ) || null === Free_Library_Source_Cursor_Contract::cursor_from_payload( $row['cursor_state'], $row['cursor_fingerprint'], (int) $version ) || null === $examined || null === $observed || null === $findings || $observed + $findings !== $examined || null === $created_by || null === $updated_by || ! self::valid_timestamp( $row['created_at'] ) || ! self::valid_timestamp( $row['updated_at'] ) || ! in_array( $row['lifecycle_state'], array( 'prepared', 'active', 'completed' ), true ) || ( null !== $row['completed_at'] && ! self::valid_timestamp( $row['completed_at'] ) ) || ( $completed && null === $row['completed_at'] ) || ( ! $completed && null !== $row['completed_at'] ) || ( 'prepared' === $row['lifecycle_state'] && ( 1 !== $revision || 0 !== $examined ) ) || ( 'active' === $row['lifecycle_state'] && 2 > $revision ) || ( $completed && ( 3 > $revision || ! Free_Library_Source_Cursor_Contract::cursor_completed( $row['cursor_state'], $row['cursor_fingerprint'], (int) $version ) ) ) ) {
			return false;
		}
		return array(
			'id'                              => $id,
			'scan_ref'                        => $row['scan_ref'],
			'scan_fingerprint'                => $row['scan_fingerprint'],
			'source_id'                       => $source_id,
			'source_configuration_generation' => $generation,
			'lifecycle_state'                 => $row['lifecycle_state'],
		);
	}
}
