<?php
/**
 * Pure, redacted diagnostics for an already-produced policy decision.
 *
 * This class deliberately does not evaluate policy. It accepts the existing
 * policy envelope and returns a bounded diagnostic shape for internal callers.
 * No value from the envelope is copied unless it belongs to a fixed allowlist.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Project a bounded diagnostic view of supplied policy records.
 *
 * The allowlists below currently describe the item policy service only
 * (`item_access` and `item_index`). Envelopes for other contract operations are
 * summarised with `unknown` fields until their vocabularies are added here.
 */
final class Free_Library_Policy_Observability {
	const SCHEMA_VERSION = 1;

	/**
	 * Summarize an existing policy envelope without retaining identifiers or
	 * arbitrary diagnostic content.
	 *
	 * @param mixed $decision Existing policy envelope.
	 * @return array<string,mixed>
	 */
	public static function summarize( $decision ) {
		$envelope = is_array( $decision ) ? $decision : array();
		$contract = self::contract_schema();

		$subject                   = array(
			'kind' => self::bounded_string(
				self::nested_value( $envelope, 'subject', 'kind' ),
				self::contract_values( $contract, 'subject_kinds' )
			),
		);
		$principal                 = array(
			'kind' => self::bounded_string(
				self::nested_value( $envelope, 'principal', 'kind' ),
				self::contract_values( $contract, 'principal_kinds' )
			),
		);
		$factor_credential_present = self::boolean_value(
			self::nested_value( $envelope, 'factors', 'credential_present' )
		);
		$credential_present        = self::boolean_value(
			self::nested_value( $envelope, 'credential', 'present' )
		);

		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'diagnostic_only' => true,
			'operation'       => self::bounded_string(
				self::value( $envelope, 'operation' ),
				self::contract_values( $contract, 'operations' )
			),
			'outcome'         => self::outcome( self::value( $envelope, 'allowed' ) ),
			'subject'         => $subject,
			'principal'       => $principal,
			'factors'         => array(
				'legacy_access_type' => self::bounded_string(
					self::nested_value( $envelope, 'factors', 'legacy_access_type' ),
					array( 'view', 'download', 'index' )
				),
				'projection_kind'    => self::bounded_string(
					self::nested_value( $envelope, 'factors', 'projection_kind' ),
					array( 'standalone', 'linked', 'owned', 'ambiguous' )
				),
				'visibility'         => self::bounded_string(
					self::nested_value( $envelope, 'factors', 'visibility' ),
					array( 'public', 'private' )
				),
				'access_level'       => self::bounded_string(
					self::nested_value( $envelope, 'factors', 'access_level' ),
					array( 'default', 'public', 'public_view_private_access', 'members_only' )
				),
				'credential_present' => $factor_credential_present,
			),
			'reason'          => array(
				'code' => self::bounded_string(
					self::nested_value( $envelope, 'reason', 'code' ),
					self::reason_codes()
				),
			),
			'credential'      => array(
				'kind'    => self::bounded_string(
					self::nested_value( $envelope, 'credential', 'kind' ),
					self::contract_values( $contract, 'credential_kinds' )
				),
				'present' => $credential_present,
			),
			'cache'           => array(
				'scope' => self::bounded_string(
					self::nested_value( $envelope, 'cache', 'scope' ),
					array( 'none' )
				),
			),
			'authority'       => self::bounded_string(
				self::value( $envelope, 'authority' ),
				array( 'canonical_policy_service.item_access', 'canonical_policy_service.item_index' )
			),
		);
	}

	/**
	 * Load only the metadata contract, when it is already available.
	 *
	 * @return array<string,mixed>
	 */
	private static function contract_schema() {
		if ( ! class_exists( 'Free_Library_Policy_Contract', false ) ) {
			return array();
		}

		return Free_Library_Policy_Contract::get_schema();
	}

	/**
	 * Return a string allowlist from the metadata contract.
	 *
	 * @param array<string,mixed> $contract Contract schema.
	 * @param string              $key Schema key.
	 * @return array<int,string>
	 */
	private static function contract_values( array $contract, $key ) {
		if ( ! isset( $contract[ $key ] ) || ! is_array( $contract[ $key ] ) ) {
			return array();
		}

		$values = array();
		foreach ( $contract[ $key ] as $candidate ) {
			if ( is_string( $candidate ) && ! in_array( $candidate, $values, true ) ) {
				$values[] = $candidate;
			}
		}
		return $values;
	}

	/**
	 * Read a top-level envelope value without coercing it.
	 *
	 * @param array<string,mixed> $envelope Envelope.
	 * @param string              $key Key.
	 * @return mixed
	 */
	private static function value( array $envelope, $key ) {
		return array_key_exists( $key, $envelope ) ? $envelope[ $key ] : null;
	}

	/**
	 * Read one nested value only when both containers are arrays.
	 *
	 * @param array<string,mixed> $envelope Envelope.
	 * @param string              $container Nested container key.
	 * @param string              $key Nested value key.
	 * @return mixed
	 */
	private static function nested_value( array $envelope, $container, $key ) {
		$nested = self::value( $envelope, $container );
		if ( ! is_array( $nested ) || ! array_key_exists( $key, $nested ) ) {
			return null;
		}
		return $nested[ $key ];
	}

	/**
	 * Preserve only a string present in the supplied bounded allowlist.
	 *
	 * @param mixed             $value Candidate value.
	 * @param array<int,string> $allowed Allowed values.
	 * @return string
	 */
	private static function bounded_string( $value, array $allowed ) {
		if ( is_string( $value ) && in_array( $value, $allowed, true ) ) {
			return $value;
		}
		return 'unknown';
	}

	/**
	 * Keep boolean fields strict so truthy strings cannot become diagnostics.
	 *
	 * @param mixed $value Candidate value.
	 * @return bool
	 */
	private static function boolean_value( $value ) {
		return is_bool( $value ) ? $value : false;
	}

	/**
	 * Derive outcome only from an actual boolean policy result.
	 *
	 * @param mixed $allowed Candidate policy result.
	 * @return string
	 */
	private static function outcome( $allowed ) {
		if ( true === $allowed ) {
			return 'allowed';
		}
		if ( false === $allowed ) {
			return 'denied';
		}
		return 'unknown';
	}

	/**
	 * Stable policy-service reason vocabulary for current item operations.
	 *
	 * @return array<int,string>
	 */
	private static function reason_codes() {
		return array(
			'legacy_item_metadata_allowed',
			'legacy_item_metadata_denied',
			'legacy_item_metadata_unavailable',
			'legacy_item_discover_allowed',
			'legacy_item_discover_denied',
			'legacy_item_content_read_allowed',
			'legacy_item_content_read_denied',
			'legacy_item_content_download_allowed',
			'legacy_item_content_download_denied',
			'item_index_allowed',
			'item_index_invalid_item',
			'item_index_not_published',
			'item_index_not_public',
			'item_index_unlisted',
			'item_index_lms_owned',
			'item_index_lms_ambiguous',
			'item_index_members_only',
			'item_index_catalogue_not_public',
			'item_index_query_failed',
			'item_index_no_public_type',
		);
	}
}
