<?php
/**
 * Private CLI transport for the exact legacy translation retirement packet.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keep private manifests and finite service outcomes out of ordinary output. */
final class Free_Library_Translation_Retirement_CLI {
	/**
	 * Execute one exact plan, apply, verify or restore operation.
	 *
	 * ## OPTIONS
	 *
	 * <operation>
	 * : plan, apply, verify or restore.
	 *
	 * --manifest=<path>
	 * : For plan, a new private path; otherwise the reviewed manifest path.
	 *
	 * [--manifest-sha256=<sha256>]
	 * : Required exact file digest for apply, verify and restore.
	 *
	 * [--yes]
	 * : Required for apply and restore.
	 *
	 * @param array<mixed>        $args One operation.
	 * @param array<string,mixed> $assoc_args Exact operation-specific arguments.
	 * @return void
	 * @throws RuntimeException Internal invariant exceptions are emitted only as finite CLI outcomes.
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$operation = self::parse_operation( $args );
		$stage     = 'arguments';
		$outcome   = 'not_committed';
		$output    = null;
		try {
			require_once __DIR__ . '/services/class-free-library-private-maintenance-manifest-file.php';
			if ( null === $operation ) {
				throw new RuntimeException();
			}
			$expected_keys = 'plan' === $operation ? array( 'manifest' ) : array( 'manifest', 'manifest-sha256' );
			if ( in_array( $operation, array( 'apply', 'restore' ), true ) ) {
				$expected_keys[] = 'yes';
			}
			if ( ! self::exact_keys( $assoc_args, $expected_keys ) || ! is_string( $assoc_args['manifest'] ?? null ) || strlen( $assoc_args['manifest'] ) > 4096 || false !== strpbrk( $assoc_args['manifest'], "\0\r\n" ) ) {
				throw new RuntimeException();
			}
			if ( in_array( $operation, array( 'apply', 'restore' ), true ) && true !== $assoc_args['yes'] ) {
				throw new RuntimeException();
			}
			$actor = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
			if ( $actor < 1 ) {
				$stage = 'actor';
				throw new RuntimeException();
			}
			if ( 'plan' === $operation ) {
				$stage = 'manifest_path';
				if ( ! Free_Library_Private_Maintenance_Manifest_File::is_private_output_path( $assoc_args['manifest'] ) ) {
					throw new RuntimeException();
				}
				$stage = 'plan';
				if ( ! class_exists( 'Free_Library_Translation_Retirement' ) ) {
					require_once __DIR__ . '/services/class-free-library-translation-retirement.php';
				}
				$manifest = Free_Library_Translation_Retirement::plan( $actor );
				if ( is_wp_error( $manifest ) || ! self::valid_manifest( $manifest, $actor ) ) {
					if ( is_wp_error( $manifest ) ) {
						$stage   = self::error_stage( $manifest, 'plan' );
						$outcome = self::error_outcome( $manifest, 'plan' );
					}
					throw new RuntimeException();
				}
				$stage = 'manifest_encode';
				$json  = wp_json_encode( $manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR );
				if ( ! is_string( $json ) || strlen( $json ) > 1048576 ) {
					throw new RuntimeException();
				}
				$stage  = 'manifest_persist';
				$digest = Free_Library_Private_Maintenance_Manifest_File::persist( $assoc_args['manifest'], $json );
				if ( ! is_string( $digest ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/D', $digest ) ) {
					throw new RuntimeException();
				}
				$output  = array(
					'manifest_sha256'   => $digest,
					'selected_count'    => count( $manifest['records'] ),
					'canonical_count'   => self::count_action( $manifest['records'], 'canonical' ),
					'placeholder_count' => self::count_action( $manifest['records'], 'archive_placeholder' ),
				);
				$outcome = 'completed';
			} else {
				$stage = 'manifest_read';
				if ( ! is_string( $assoc_args['manifest-sha256'] ?? null ) ) {
					throw new RuntimeException();
				}
				$manifest = Free_Library_Private_Maintenance_Manifest_File::read( $assoc_args['manifest'], $assoc_args['manifest-sha256'] );
				if ( null === $manifest ) {
					throw new RuntimeException();
				}
				$stage = 'service';
				if ( ! class_exists( 'Free_Library_Translation_Retirement' ) ) {
					require_once __DIR__ . '/services/class-free-library-translation-retirement.php';
				}
				$result = match ( $operation ) {
					'apply' => Free_Library_Translation_Retirement::apply( $manifest, $actor ),
					'verify' => Free_Library_Translation_Retirement::verify( $manifest, $actor ),
					'restore' => Free_Library_Translation_Retirement::restore( $manifest, $actor ),
					default => throw new RuntimeException(),
				};
				if ( is_wp_error( $result ) ) {
					$stage   = self::error_stage( $result, $operation );
					$outcome = self::error_outcome( $result, $operation );
					throw new RuntimeException();
				}
				if ( ! self::valid_result( $result, $manifest, $operation ) ) {
					$outcome = 'unknown';
					throw new RuntimeException();
				}
				$output  = $result;
				$outcome = 'completed';
			}
		} catch ( Throwable $throwable ) {
			if ( 'completed' === $outcome ) {
				$outcome = 'unknown';
			}
		}
		if ( ! is_array( $output ) ) {
			$output = array(
				'operation' => $operation,
				'outcome'   => $outcome,
				'stage'     => self::closed_stage( $stage ),
			);
		}
		try {
			$json = wp_json_encode( $output, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
		} catch ( Throwable $throwable ) {
			$json    = null;
			$outcome = 'unknown';
		}
		if ( ! is_string( $json ) ) {
			$json = '{"outcome":"unknown"}';
		}
		WP_CLI::line( $json );
		if ( 'completed' !== $outcome ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Parse only the one exact supported positional command.
	 *
	 * @param array<mixed> $args Positional CLI arguments.
	 * @return string|null Supported operation or invalid.
	 */
	private static function parse_operation( array $args ): ?string {
		if ( 1 !== count( $args ) ) {
			return null;
		}
		return match ( $args[0] ?? null ) {
			'plan'    => 'plan',
			'apply'   => 'apply',
			'verify'  => 'verify',
			'restore' => 'restore',
			default   => null,
		};
	}

	/**
	 * Validate the private manifest envelope before it reaches disk.
	 *
	 * @param mixed $manifest Candidate manifest.
	 * @param int   $actor Explicit principal.
	 * @return bool Whether the outer envelope matches.
	 */
	private static function valid_manifest( mixed $manifest, int $actor ): bool {
		if ( ! is_array( $manifest ) || ! self::exact_keys( $manifest, array( 'schema_version', 'family', 'installation_binding', 'actor_id', 'records', 'aliases_before', 'created_at' ) ) || 1 !== $manifest['schema_version'] || 'translation_table' !== $manifest['family'] || ! is_string( $manifest['installation_binding'] ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/D', $manifest['installation_binding'] ) || $actor !== $manifest['actor_id'] || ! is_array( $manifest['records'] ) || ! array_is_list( $manifest['records'] ) || count( $manifest['records'] ) < 1 || count( $manifest['records'] ) > 100 ) {
			return false;
		}
		foreach ( $manifest['records'] as $record ) {
			if ( ! is_array( $record ) || ! self::exact_keys( $record, array( 'legacy', 'item', 'versions', 'action', 'version_id', 'file_proof' ) ) || ! is_string( $record['action'] ) || ! in_array( $record['action'], array( 'canonical', 'archive_placeholder' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Validate the exact finite service result before output.
	 *
	 * @param mixed               $result Candidate result.
	 * @param array<string,mixed> $manifest Reviewed manifest.
	 * @param string              $operation Expected operation.
	 * @return bool Whether result matches the finite envelope.
	 */
	private static function valid_result( mixed $result, array $manifest, string $operation ): bool {
		$expected = array( 'schema_version', 'family', 'operation', 'outcome', 'manifest_digest', 'selected_count', 'canonical_count', 'placeholder_count', 'replay' );
		if ( ! is_array( $result ) || ! self::exact_keys( $result, $expected ) || 1 !== $result['schema_version'] || 'translation_table' !== $result['family'] || $operation !== $result['operation'] || 'completed' !== $result['outcome'] || ! is_string( $result['manifest_digest'] ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/D', $result['manifest_digest'] ) || ! is_int( $result['selected_count'] ) || ! is_int( $result['canonical_count'] ) || ! is_int( $result['placeholder_count'] ) || ! is_bool( $result['replay'] ) ) {
			return false;
		}
		$canonical = self::count_action( $manifest['records'], 'canonical' );
		return count( $manifest['records'] ) === $result['selected_count'] && $canonical === $result['canonical_count'] && count( $manifest['records'] ) - $canonical === $result['placeholder_count'];
	}

	/**
	 * Count one action from a validated record list.
	 *
	 * @param list<array<string,mixed>> $records Validated record list.
	 * @param string                    $action Fixed action name.
	 * @return int Number of matching records.
	 */
	private static function count_action( array $records, string $action ): int {
		$count = 0;
		foreach ( $records as $record ) {
			if ( $action === $record['action'] ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Compare exact argument or result field sets without key-order dependence.
	 *
	 * @param array<string,mixed> $value Candidate object fields.
	 * @param array               $expected Exact expected keys.
	 * @phpstan-param list<string> $expected
	 * @return bool Whether the field sets match.
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		return count( $value ) === count( $expected ) && array() === array_diff( $expected, array_keys( $value ) );
	}

	/**
	 * Return only a closed error stage from the corresponding service.
	 *
	 * @param WP_Error $error Service error.
	 * @param string   $operation Service operation.
	 * @return string Closed stage.
	 */
	private static function error_stage( WP_Error $error, string $operation ): string {
		$data = $error->get_error_data();
		if ( $error->get_error_code() !== 'translation_retirement_' . $operation . '_failed' || ! is_array( $data ) || ! self::exact_keys( $data, array( 'stage', 'outcome' ) ) || ! is_string( $data['stage'] ) ) {
			return 'service';
		}
		return self::closed_stage( $data['stage'] );
	}

	/**
	 * Return only a closed error outcome from the corresponding service.
	 *
	 * @param WP_Error $error Service error.
	 * @param string   $operation Service operation.
	 * @return string Closed outcome.
	 */
	private static function error_outcome( WP_Error $error, string $operation ): string {
		$data = $error->get_error_data();
		if ( $error->get_error_code() === 'translation_retirement_' . $operation . '_failed' && is_array( $data ) && self::exact_keys( $data, array( 'stage', 'outcome' ) ) && in_array( $data['outcome'], array( 'not_committed', 'unknown', 'committed_drift' ), true ) ) {
			return $data['outcome'];
		}
		return 'not_committed';
	}

	/**
	 * Keep CLI failure reports within the service's finite stage vocabulary.
	 *
	 * @param string $stage Untrusted stage.
	 * @return string One finite stage.
	 */
	private static function closed_stage( string $stage ): string {
		$stages = array(
			'arguments',
			'actor',
			'manifest_path',
			'manifest',
			'manifest_encode',
			'manifest_persist',
			'manifest_read',
			'service',
			'input',
			'binding',
			'schema',
			'snapshot',
			'transaction_probe',
			'family_lock',
			'item_storage_locks',
			'transaction_start',
			'receipt',
			'receipt_lock',
			'reproof',
			'legacy_delete',
			'alias_write',
			'postimage',
			'receipt_insert',
			'receipt_readback',
			'replay_postimage',
			'restore_replay_postimage',
			'restore_postimage',
			'restore_legacy_insert',
			'restore_alias_write',
			'restore_preimage',
			'restore_receipt_insert',
			'restore_receipt_readback',
			'commit',
			'lock_release',
			'result',
		);
		return in_array( $stage, $stages, true ) ? $stage : 'service';
	}
}
