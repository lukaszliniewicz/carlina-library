<?php
/**
 * Readiness and pinned-contract access for passive metadata translation runs.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the run-table readiness probe and the vendored protocol contract.
 *
 * This class performs read-only probes. Table creation belongs to the explicit
 * plugin upgrade path; ordinary reads never run DDL.
 */
final class Free_Library_Translation_Runs_Schema {
	/**
	 * Result kind declared to the shared translation protocol.
	 */
	const KIND = 'library_item_metadata_translation';

	/**
	 * Anchored unit identifier pattern.
	 */
	const UNIT_PATTERN = '^library-item:[1-9][0-9]*:(?:title|description)$';

	/**
	 * Product instruction appended to the shared protocol instructions.
	 *
	 * The lean profile declares the same formats in its manifest instead.
	 */
	const INSTRUCTION = 'The title is plain text with no markup or line breaks; the description is HTML and must keep the source\'s tags and attributes exactly, translating only text.';

	/**
	 * Owner ceiling for lean packet units.
	 */
	const LEAN_MAX_UNITS = 32;

	/**
	 * Required columns for each run table.
	 *
	 * @var array<string,list<string>>
	 */
	const COLUMNS = array(
		'translation_runs'       => array( 'id', 'run_key', 'owner_user_id', 'kind', 'target_language', 'options_json', 'idempotency_key', 'request_fingerprint', 'status', 'counts_json', 'units_json', 'protocol_hash', 'checks_voided', 'checks_recorded', 'created_at', 'updated_at' ),
		'translation_batches'    => array( 'id', 'run_id', 'sequence', 'status', 'units_json', 'lease_token_hash', 'lease_expires_at', 'attempt_count', 'submission_fingerprint', 'submitting_since', 'next_batch_id', 'next_lease_token_hash', 'reply_json', 'created_at', 'updated_at' ),
		'translation_run_units'  => array( 'id', 'run_id', 'unit_id', 'item_id', 'field_key', 'status', 'reason', 'problems', 'offered', 'batch_id', 'source_fingerprint', 'source_hash', 'expected_revision', 'handed_json', 'handed_at', 'unit_json', 'worker', 'probe', 'probe_of_json', 'checked_text', 'checked_version_id', 'current_fingerprint', 'written_fingerprint', 'created_at', 'updated_at' ),
	);

	/**
	 * Return the canonical run journal table names.
	 *
	 * @param object|null $database Optional wpdb-like database.
	 * @return array{translation_runs:string,translation_batches:string,translation_run_units:string}
	 */
	public static function tables( $database = null ): array {
		global $wpdb;
		$database = $database ?? $wpdb;
		$prefix   = isset( $database->prefix ) && is_string( $database->prefix ) ? $database->prefix : '';
		return array(
			'translation_runs'      => $prefix . 'free_library_translation_runs',
			'translation_batches'   => $prefix . 'free_library_translation_batches',
			'translation_run_units' => $prefix . 'free_library_translation_run_units',
		);
	}

	/**
	 * Check that both run tables exist with their expected columns.
	 *
	 * @param object|null $database Optional wpdb-like database.
	 * @return bool Whether the run journal is ready.
	 */
	public static function ready( $database = null ): bool {
		global $wpdb;
		$database = $database ?? $wpdb;
		if ( ! is_object( $database ) || ! method_exists( $database, 'get_var' ) || ! method_exists( $database, 'prepare' ) ) {
			return false;
		}
		foreach ( self::tables( $database ) as $key => $table ) {
			$database->last_error = '';
			$pattern              = method_exists( $database, 'esc_like' ) ? $database->esc_like( $table ) : $table;
			$found                = $database->get_var( $database->prepare( 'SHOW TABLES LIKE %s', $pattern ) );
			if ( $found !== $table || ! self::clean( $database->last_error ?? null ) ) {
				return false;
			}
			$database->last_error = '';
			$rows                 = $database->get_results( $database->prepare( 'SHOW COLUMNS FROM %i', $table ), ARRAY_A );
			if ( ! is_array( $rows ) || ! self::clean( $database->last_error ?? null ) ) {
				return false;
			}
			$columns = array();
			foreach ( $rows as $row ) {
				if ( is_array( $row ) && isset( $row['Field'] ) && is_string( $row['Field'] ) ) {
					$columns[] = $row['Field'];
				}
			}
			// dbDelta appends columns added later, so compare as sets, not by position.
			$expected = self::COLUMNS[ $key ];
			sort( $expected );
			sort( $columns );
			if ( $expected !== $columns ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check an exact empty database diagnostic.
	 *
	 * @param mixed $diagnostic Database diagnostic value.
	 * @return bool Whether the diagnostic is exactly the empty string.
	 */
	private static function clean( $diagnostic ): bool {
		return is_string( $diagnostic ) && '' === $diagnostic;
	}

	/**
	 * Load the pinned contract when no other consumer has already loaded one.
	 *
	 * @return bool Whether a revision-3-or-later contract with the lean API is available.
	 */
	public static function contract_ready(): bool {
		if ( ! class_exists( 'IARF_Translation_Contract_V1', false ) ) {
			require_once dirname( __DIR__ ) . '/translation-v1/class-translation-contract-v1.php';
		}
		// A host may preload an older copy that PHPStan cannot see.
		$methods = class_exists( 'IARF_Translation_Contract_V1', false )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'manifest_for' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'fingerprint' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'canonical_json' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'limits' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'manifest_lean' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'lean_unit' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'lean_packet' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'glossary' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'unit_bytes' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'fit_packet' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'unit_problem' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'markup_problem' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'result_problem' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'reply_problems' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'selector' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'cursor_encode' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'cursor_decode' );
		if ( ! $methods ) {
			return false;
		}
		// A host may preload a revision-2 copy without the REVISION constant.
		// @phpstan-ignore-next-line function.alreadyNarrowedType
		return defined( 'IARF_Translation_Contract_V1::REVISION' ) && IARF_Translation_Contract_V1::REVISION >= 4;
	}

	/**
	 * Check that the revision 5 check pass is available.
	 *
	 * Translation keeps the revision 4 floor. A check run needs the probe
	 * chooser as well as the check manifest and unit builder, and the probe
	 * chooser only exists from revision 5. The revision constant is read here,
	 * never in a constant expression, property default or parameter default,
	 * so a host that preloaded an older copy fails the test rather than a
	 * fatal.
	 *
	 * @return bool Whether the check pass is available.
	 */
	public static function check_ready(): bool {
		if ( ! self::contract_ready() ) {
			return false;
		}
		if ( ! class_exists( 'IARF_Translation_Contract_V1', false ) ) {
			return false;
		}
		// @phpstan-ignore-next-line function.alreadyNarrowedType
		$methods = method_exists( 'IARF_Translation_Contract_V1', 'manifest_check' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'check_unit' )
			// @phpstan-ignore-next-line function.alreadyNarrowedType
			&& method_exists( 'IARF_Translation_Contract_V1', 'check_probes' );
		if ( ! $methods ) {
			return false;
		}
		// @phpstan-ignore-next-line function.alreadyNarrowedType
		return defined( 'IARF_Translation_Contract_V1::REVISION' ) && IARF_Translation_Contract_V1::REVISION >= 5;
	}

	/**
	 * Build the exact Library metadata manifest.
	 *
	 * @return array<string,mixed>|WP_Error Full manifest or a not-ready error.
	 */
	public static function manifest() {
		if ( ! self::contract_ready() ) {
			return self::not_ready_error( 'The passive translation contract revision is unavailable.' );
		}
		try {
			return IARF_Translation_Contract_V1::manifest_for(
				self::KIND,
				self::UNIT_PATTERN,
				array( 'title', 'description' ),
				array( self::INSTRUCTION )
			);
		} catch ( Throwable $error ) {
			return self::not_ready_error( 'The passive translation manifest is unavailable.' );
		}
	}

	/**
	 * Build the exact lean Library metadata manifest from frozen run options.
	 *
	 * One unit is one field of one item. The manifest declares the single field
	 * `text` as plain text; a description unit overrides its format to html.
	 * The run's frozen `pass` makes this a revision 4 manifest, which is what
	 * lets units carry `about` and `current`.
	 *
	 * @param array<string,mixed> $frozen Frozen run options.
	 * @return array<string,mixed> Lean manifest.
	 * @throws InvalidArgumentException When the frozen options are not a valid lean manifest.
	 */
	public static function lean_manifest( array $frozen ): array {
		return IARF_Translation_Contract_V1::manifest_lean(
			self::KIND,
			self::UNIT_PATTERN,
			array( 'text' ),
			array(),
			array(
				'formats'         => array( 'text' => 'plain' ),
				'pass'            => is_string( $frozen['pass'] ?? null ) ? $frozen['pass'] : 'translate',
				'max_units'       => $frozen['max_units'],
				'source_language' => $frozen['source_language'],
				'target_language' => $frozen['target_language'],
				'glossary'        => $frozen['glossary'],
			)
		);
	}

	/**
	 * Build the exact Library check manifest from frozen run options.
	 *
	 * It declares the same single `text` field as a translation manifest; a
	 * description unit overrides the format to html and every unit carries the
	 * English beside the translation under check.
	 *
	 * @param array<string,mixed> $frozen Frozen run options.
	 * @return array<string,mixed> Check manifest.
	 * @throws InvalidArgumentException When the frozen options are not a valid check manifest.
	 */
	public static function check_manifest( array $frozen ): array {
		return IARF_Translation_Contract_V1::manifest_check(
			self::KIND,
			self::UNIT_PATTERN,
			array( 'text' ),
			array(),
			array(
				'formats'         => array( 'text' => 'plain' ),
				'max_units'       => $frozen['max_units'],
				'source_language' => $frozen['source_language'],
				'target_language' => $frozen['target_language'],
				'glossary'        => $frozen['glossary'],
			)
		);
	}

	/**
	 * Build the manifest of one run's pass from its frozen options.
	 *
	 * @param array<string,mixed> $frozen Frozen run options.
	 * @return array<string,mixed> Manifest.
	 * @throws InvalidArgumentException When the frozen options are not a valid manifest.
	 */
	public static function manifest_for_run( array $frozen ): array {
		$pass = is_string( $frozen['pass'] ?? null ) ? (string) $frozen['pass'] : 'translate';
		return 'check' === $pass ? self::check_manifest( $frozen ) : self::lean_manifest( $frozen );
	}

	/**
	 * Build the finite not-ready error shared by the gate and contract checks.
	 *
	 * @param string $message Optional safe diagnostic message.
	 * @return WP_Error Not-ready error.
	 */
	public static function not_ready_error( string $message = '' ) {
		return new WP_Error(
			'translation_runs_not_ready',
			'' !== $message ? $message : __( 'Passive translation runs are not ready.', 'free-library' ),
			array( 'status' => 503 )
		);
	}
}
